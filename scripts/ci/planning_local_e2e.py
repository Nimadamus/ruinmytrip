"""Run from repo root with PHP, Playwright and a migrated database/dev.sqlite.
Only a disposable copy is written. No external network or outgoing mail.
"""
import datetime as dt
import os
import shutil
import sqlite3
import subprocess
import tempfile
import time
import uuid
from pathlib import Path
from playwright.sync_api import sync_playwright

BASE = 'http://127.0.0.1:19486'


def exercise(browser, db):
    def new_page():
        context = browser.new_context(viewport={'width': 360, 'height': 820}, service_workers='block')
        context.route('**/*', lambda r: r.continue_() if r.request.url.startswith(BASE + '/') else r.abort())
        page = context.new_page()
        page.set_default_timeout(12000)
        return page

    def visit(page, path):
        response = page.goto(BASE + path)
        assert response.status == 200, (path, response.status)
        assert page.evaluate('document.documentElement.scrollWidth <= innerWidth'), path

    def member():
        page = new_page()
        visit(page, '/register')
        email = uuid.uuid4().hex[:12] + '@example.invalid'
        page.fill('#email', email)
        page.fill('#password', uuid.uuid4().hex)
        page.check('[data-show-password] input')
        assert page.get_attribute('#password', 'type') == 'text'
        page.uncheck('[data-show-password] input')
        page.check('[name=age_ok]')
        page.click('form[action$="/register"] .btn-block')
        # No delivery service in this test. The separate member journey tests token confirmation.
        with db:
            uid = db.execute('SELECT id FROM users WHERE email=?', (email,)).fetchone()[0]
            db.execute('UPDATE users SET email_verified_at=CURRENT_TIMESTAMP WHERE id=?', (uid,))
        visit(page, '/meetup/new')
        if '/account/age' in page.url:
            page.fill('[name=dob]', '1990-05-02')
            page.click('form[action$="/account/age"] button')
        return page, uid

    def check_budget(page):
        box = page.locator('[data-trip-budget]')
        box.locator('summary').click()
        assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
        assert box.locator('input').evaluate_all("els => els.every(e => !e.form && !e.name)")
        box.locator('[data-people]').fill('2')
        for key, value in dict(stay='100', daily='20', travel='50', shared='10', limit='200').items():
            box.locator(f'[data-cost="{key}"]').fill(value)
        result = box.locator('output')
        assert '430.00 total' in result.inner_text(), result.inner_text()
        assert '15.00 over budget' in result.inner_text()
        box.locator('[data-cost=daily]').fill('-5')
        assert 'Use amounts' in result.inner_text()
        box.locator('[data-clear-budget]').click()
        assert '0.00 total' in result.inner_text()
        box.locator('summary').click()

    host, uid = member()
    city = str(db.execute("SELECT id FROM destinations WHERE slug='lisbon-portugal'").fetchone()[0])
    first = dt.date.today() + dt.timedelta(days=30)
    last = first + dt.timedelta(days=2)
    visit(host, f'/trip/new?destination_id={city}&date_from={first}&date_to={last}')
    assert '2 nights' in host.inner_text('#stay-length')
    check_budget(host)
    host.select_option('#visibility', 'private')
    host.locator('form[action$="/trip/new"] button[type=submit]').first.click()
    assert db.execute('SELECT visibility FROM trips WHERE user_id=? ORDER BY id DESC', (uid,)).fetchone()[0] == 'private'
    print('PASS private trip and stay length')
    visit(host, '/meetup/new')
    host.fill('#title', 'Local QA only')
    host.select_option('#destination_id', city)
    host.fill('#date_start', f'{first}T12:00')
    host.fill('#description', 'Isolated QA test record for public meeting form validation only.')
    host.check('[name=safety_ack]')
    host.click('form[action$="/meetup/new"] button[type=submit]')
    mid = db.execute('SELECT id FROM meetups WHERE host_id=?', (uid,)).fetchone()[0]
    guest, _ = member()
    visit(guest, '/meetups')
    guest.select_option('[data-meet-filter] select', label='Lisbon')
    card = guest.locator(f'[data-meet-city] a[href$="/meetup/{mid}"]')
    assert card.is_visible()
    after = guest.locator('[data-meet-filter] input').first
    after.fill(str(last))
    assert not card.is_visible()
    link = guest.locator('[data-buddy-fallback] a')
    assert link.is_visible() and 'where=Lisbon' in link.get_attribute('href') and str(last) in link.get_attribute('href')
    guest.click('[data-meet-filter] button')
    assert not link.is_visible()
    card.click()
    rsvp = guest.locator('form[action$="/rsvp"] button')
    rsvp.click()
    assert 'Cancel RSVP' in rsvp.inner_text()
    rsvp.click()
    assert 'Cancel RSVP' not in rsvp.inner_text()
    print('PASS host, filter, discover, RSVP and withdraw')
    visit(guest, '/tourist-tax-calculator?city=tokyo&arrival=2027-03-31&people=2&price=13550&nights=2')
    assert '1,010' in guest.inner_text('.tt-total')
    print('PASS Tokyo transition')
    visitor = new_page()
    visit(visitor, '/plan')
    visitor.fill('#pf-from', str(first))
    visitor.fill('#pf-to', str(last))
    check_budget(visitor)
    visitor.fill('#pf-to', str(first))
    visitor.click('[data-trip-budget] summary')
    visitor.fill('[data-cost=stay]', '125')
    visitor.fill('[data-cost=daily]', '10.50')
    assert '21.00 total' in visitor.inner_text('[data-trip-budget] output')
    print('PASS guest and member budgets, day trip, reset and no-match buddy handoff')

    # Exercise the empty state in the disposable fixture after the RSVP checks.
    with db:
        db.execute("UPDATE meetups SET date_start='2000-01-01 00:00:00'")
        db.execute("UPDATE trips SET visibility='private'")
    for width in (320, 1366):
        visitor.set_viewport_size({'width': width, 'height': 850})
        visit(visitor, '/meetups')
        search = visitor.locator('[data-buddy-search]')
        search.locator('[name=where]').fill('Lisbon')
        search.locator('[name=from]').fill(str(last))
        search.locator('[name=to]').fill(str(first))
        assert not search.evaluate('form => form.checkValidity()')
        search.locator('[name=from]').fill(str(first))
        search.locator('[name=to]').fill(str(last))
        search.locator('button').click()
        visitor.wait_for_url('**/buddies?**')
        for field, value in dict(where='Lisbon', from_=str(first), to=str(last)).items():
            assert visitor.input_value(f'.buddy-search [name={field.rstrip("_")}]') == value
    print('PASS empty meetup search on mobile and desktop')


if __name__ == '__main__':
    with tempfile.TemporaryDirectory() as tmp, sync_playwright() as p:
        db_path = Path(tmp) / 'test.sqlite'
        shutil.copyfile('database/dev.sqlite', db_path)
        env = dict(os.environ, RMT_SQLITE=str(db_path), RMT_APP_URL=BASE, RMT_DESIGN_V2='all',
                   APP_ENV='local', DATABASE_URL='', RESEND_API_KEY='', RMT_PAGE_CACHE='0')
        php = os.environ.get('PHP', 'php')
        check = ('require "app/loadconfig.php"; $c = rmt_load_config(); '
                 'if ($c["db_driver"] !== "sqlite" || $c["sqlite_path"] !== getenv("RMT_SQLITE")) exit(1);')
        subprocess.run([php, '-r', check], env=env, check=True,
                       creationflags=getattr(subprocess, 'CREATE_NO_WINDOW', 0))
        server = subprocess.Popen([php, '-S', BASE[7:], '-t', 'public', 'public/router.php'],
                                  env=env, stderr=subprocess.DEVNULL,
                                  creationflags=getattr(subprocess, 'CREATE_NO_WINDOW', 0))
        conn = sqlite3.connect(db_path)
        try:
            time.sleep(0.6)
            assert server.poll() is None
            browser = p.chromium.launch(headless=True, channel=os.environ.get('E2E_CHANNEL') or None)
            exercise(browser, conn)
            browser.close()
        finally:
            conn.close()
            server.terminate()
            server.wait()
