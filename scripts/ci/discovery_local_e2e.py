"""Run from repo root with PHP, Playwright and a migrated database/dev.sqlite.
Only a disposable copy is written. No external network or outgoing mail.
"""
import os
import shutil
import sqlite3
import subprocess
import tempfile
import time
from pathlib import Path
from playwright.sync_api import sync_playwright

BASE = 'http://127.0.0.1:19487'


def exercise(browser, db):
    for width in (360, 1366):
        ctx = browser.new_context(viewport={'width': width, 'height': 820}, service_workers='block')
        ctx.route('**/*', lambda r: r.continue_() if r.request.url.startswith(BASE + '/') else r.abort())
        page = ctx.new_page()
        page.set_default_timeout(6000)
        errors = []
        page.on('pageerror', lambda err: errors.append(str(err)))

        def visit(path):
            response = page.goto(BASE + path)
            assert response.status == 200, (path, response.status)
            assert page.evaluate('document.documentElement.scrollWidth <= innerWidth'), path
            assert not page.get_by_text('Fatal error', exact=False).count(), path
            print(width, path, page.title()[:65], flush=True)

        visit('/')
        for cta, path in [('home_card_reviews','/reviews'),('home_meetups','/meetups'),('home_locals','/hosts-locals')]:
            assert page.locator(f'.p1-value [data-cta={cta}]').get_attribute('href').endswith(path)
        assert page.locator('.v2-acts [data-cta=nav_join]').first.is_visible()
        visit('/hosts-locals')
        visit('/meetups')
        visit('/reviews')
        assert page.locator('article.card').count() > 0
        page.select_option('.review-search [name=city]', 'lisbon-portugal')
        page.select_option('.review-search [name=source]', 'travelers')
        page.click('.review-search button')
        page.get_by_text('Most helpful', exact=True).click()
        assert 'city=lisbon-portugal' in page.url and 'source=travelers' in page.url
        assert 'Researched by RuinMyTrip' not in page.inner_text('body')
        assert 'destination=' in page.get_by_text('Write a Review', exact=True).first.get_attribute('href')
        page.locator('[data-cta=city_locals]').first.click()
        assert '/hosts-locals/destinations/lisbon-portugal' in page.url
        assert page.locator('h1').first.inner_text().endswith('Lisbon')
        visit('/d/banff-canada')
        assert page.locator('#banff-check').count() == 1
        invitation = page.locator('[data-share-url*="city-review-invite"]')
        if invitation.count():
            invite = invitation.first.get_attribute('data-share-url')
            assert invite.startswith(BASE + '/review/new?destination=')
            page.goto(invite)
            assert page.locator('[name=destination_id]').first.input_value() == str(db.execute(
                "SELECT id FROM destinations WHERE slug='banff-canada'").fetchone()[0])
            print('PASS preselected city on review invite')
        visit('/g/zanzibar-tanzania-travel-guide')
        assert page.locator('#znz-check').count() == 1
        assert 'Hotel Fees and Beaches' in page.title()
        visit('/blog/san-francisco-hotel-tax-2026')
        page.fill('section[aria-labelledby=sf-quote] [name=price]', '300')
        page.click('section[aria-labelledby=sf-quote] button')
        assert '42' in page.inner_text('.tt-total')
        assert not errors, errors
        print('PASS discovery and calculator', width)
        ctx.close()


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
