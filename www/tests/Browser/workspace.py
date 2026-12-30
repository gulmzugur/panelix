"""Read-only Playwright checks for an authenticated Panelix admin workspace.

Run with python www/tests/Browser/workspace.py https://your-panel-host.
Sign in manually in the temporary browser. No cookies are saved to disk.
"""
import argparse
from urllib.parse import urlsplit

from playwright.sync_api import expect, sync_playwright


def check_workspace(page):
    page.goto("/firewall#waf")
    page.locator('[data-pane="waf"] a[href*="/advanced"]').first.click()
    expect(page.locator(".px-config")).to_be_visible()
    site = urlsplit(page.url).path.removesuffix("/advanced")
    expect(page.locator("main[data-scope=domain]")).to_be_visible()
    expect(page.locator("main .px-sections")).to_have_count(0)
    page.locator(".px-return").click()
    expect(page.locator('[data-pane="waf"]')).to_be_visible()

    account = site.split("/domain/")[0]
    for path, scope in [(account, "account"), (site + "/settings", "domain")]:
        response = page.goto(path)
        assert response and response.status == 200
        expect(page.locator("main")).to_have_attribute("data-scope", scope)
        page.keyboard.press("Control+k")
        palette = page.locator("#theme-search")
        expect(palette).to_be_visible()
        assert not palette.get_attribute("data-url")
        for href in palette.locator("nav a").evaluate_all("links => links.map(link => link.pathname)"):
            if scope == "domain" and "/domain/" in href:
                assert href == site or href.startswith(site + "/")
            if "/account/" in href:
                assert href == account or href.startswith(account + "/")
        if scope == "domain":
            palette.locator("input").fill(".htaccess")
            expect(palette.locator("nav a:visible")).to_have_count(1)
            expect(palette.locator("nav a:visible")).to_have_attribute("href", site + "/nginx#htaccess")
        page.keyboard.press("Escape")
        expect(palette).to_be_hidden()

    page.goto(site + "/settings?view=nginx")
    assert urlsplit(page.url).path == site + "/nginx"
    expect(page.locator("#htaccess")).to_be_visible()
    expect(page.locator("#f-rules")).to_have_css("height", "200px")
    expect(page.locator("#htaccess [role=switch]")).to_have_count(1)
    expect(page.get_by_text("NGINX · nginx.conf", exact=True).first).to_be_visible()
    page.goto(site + "/security")
    expect(page.locator("main[data-scope=domain]")).to_be_visible()
    assert "/domain/" in page.url
    page.goto(site + "/subdomains")
    page.locator("[data-dialog=new-subdomain]").first.click()
    prefix = page.locator("input[name=prefix]")
    for value, valid in [("shop", True), ("a.b", False), ("-app", False), ("app-", False), ("app-2", True)]:
        prefix.fill(value)
        assert prefix.evaluate("el => el.checkValidity()") == valid
    page.keyboard.press("Escape")
    page.goto(site + "/files")
    page.set_viewport_size({"width": 1440, "height": 800})
    expect(page.locator(".folder-tree")).to_have_css("overflow-y", "visible")
    expect(page.locator(".px-filter")).to_be_visible()
    page.wait_for_function('''() => {
      const left = document.querySelector('.folder-tree')
      const right = document.querySelector('.file-split > .file-body')
      return left.offsetHeight === right.offsetHeight && left.scrollHeight <= left.clientHeight + 1
    }''')
    page.set_viewport_size({"width": 320, "height": 640})
    toggle = page.locator(".px-tree-title button")
    toggle.click()
    expect(toggle).to_have_attribute("aria-expanded", "true")
    toggle.click()
    page.set_viewport_size({"width": 1280, "height": 800})
    create = page.locator("button").filter(has_text="Yeni klasör").first
    if create.count():
        create.click()
        modal = page.locator("dialog.px-file-modal[open]")
        expect(modal).to_be_visible()
        assert modal.evaluate("el => Math.abs(el.getBoundingClientRect().left*2 + el.offsetWidth - innerWidth) < 4")
        page.keyboard.press("Escape")
    page.goto("/accounts")
    expect(page.locator("main .px-sections")).to_have_count(0)
    expect(page.locator("main[data-scope=root]")).to_be_visible()

    for path, trigger in [
        ("/accounts", "[data-dialog=new-account]"),
        ("/settings?tab=api", "[data-dialog=create-token]"),
        ("/docker", "[data-dialog=run-container]"),
    ]:
        page.goto(path)
        button = page.locator(trigger).first
        expect(button).to_be_visible()
        button.focus()
        page.keyboard.press("Enter")
        sheet = page.locator("dialog.sheet[open]")
        expect(sheet).to_be_visible()
        if path == "/accounts":
            unlimited = sheet.locator("[data-unlimited=maxDomains]")
            unlimited.check()
            expect(sheet.locator("[name=maxDomains]")).to_be_hidden()
            unlimited.uncheck()
            expect(sheet.locator("[name=maxDomains]")).to_be_visible()
        for width, height in [(360, 740), (320, 480), (914, 370), (1280, 800)]:
            page.set_viewport_size({"width": width, "height": height})
            page.wait_for_function("document.body.scrollWidth <= innerWidth + 1")
            sheet.locator("footer").scroll_into_view_if_needed()
            expect(sheet.locator("footer")).to_be_in_viewport(ratio=0.95)
            assert sheet.evaluate("el => el.scrollWidth <= el.clientWidth + 1"), (path, width)
        page.keyboard.press("Escape")
        expect(sheet).to_have_count(0)
        expect(button).to_be_focused()


def wait_for_layout(page):
    page.evaluate("""async () => {
        await new Promise(done => requestAnimationFrame(() => requestAnimationFrame(done)))
        const finite = document.getAnimations().filter(a =>
            a.playState === 'running' && a.effect.getComputedTiming().endTime <= 600)
        await Promise.allSettled(finite.map(a => a.finished))
    }""")


def audit_workspace(page, axe):
    """Optional read-only sweep. Use an admin fixture with a site and configured mail."""
    page.goto("/firewall#waf")
    href = page.locator('[data-pane="waf"] a[href*="/advanced"]').first.get_attribute("href")
    site = urlsplit(href).path.removesuffix("/advanced")
    account = site.split("/domain/")[0]
    urls = """
    /dashboard /profile /accounts /account/new /users /settings
    /tokens /notifications /server /runtimes /processes /services
    /operations /changes /security /security/blocks /firewall /fail2ban
    /monitoring /uptime /health /analytics /traffics /activity
    /audits /logs /domains /sites /catalog /deployments
    /cron /supervisors /databases /redis /redis/config /backups
    /backups/plans /backups/targets /docker /docker/compose /docker/images /docker/networks
    /docker/volumes /mail /mail/server /mail/routing /mail/queue /mail/logs
    /mail/setup /mail/mailboxes /cloudflare /integrations/smtp /integrations
    """.split()
    urls.extend(account + suffix for suffix in (
        '', '/activity', '/settings', '/limits', '/users', '/sites', '/databases', '/domain/new', '/docker', '/mail', '/mail/mailboxes', '/mail/setup', '/mail/routing'
    ))
    urls.extend(site + suffix for suffix in (
        '', '/advanced', '/security', '/settings', '/settings?view=nginx', '/subdomains', '/certificates', '/php', '/users', '/files', '/databases', '/redis', '/backups', '/deploy', '/cron', '/supervisor', '/monitoring', '/logs', '/mail', '/mail/setup'
    ))
    urls.extend((
        '/firewall#waf', '/firewall#events', '/settings?tab=api', '/mail/mailboxes?tab=aliases', site+'/nginx', '/fail2ban/jail/sshd',
        '/settings?tab=notifications', '/settings?tab=security', '/settings?tab=backups', '/profile#security', '/activity?target=account', '/activity?actor=user', '/docker?section=containers', '/mail/logs', '/backups/plans', site+'/advanced?from=firewall',
    ))
    failures = []
    for path in dict.fromkeys(urls):
        page.set_viewport_size({"width": 1366, "height": 830})
        response = page.goto(path)
        if response is None:  # Fragment-only navigation reuses the document.
            response = page.reload()
        label = path.replace(site, "SITE").replace(account, "ACCOUNT")
        if not response or response.status != 200 or urlsplit(page.url).path == "/login":
            failures.append((label, "HTTP or login"))
            continue
        page.add_script_tag(path=axe)
        page.evaluate("document.fonts.ready")
        wait_for_layout(page)
        violations = page.evaluate("""async () => {
            const result = await axe.run({
                rules: {'color-contrast-enhanced': {enabled: true}},
                runOnly: {type:'tag', values:['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag2aaa','wcag22aa']}
            })
            return result.violations.map(v => [v.id, v.nodes.length])
        }""")
        if violations:
            failures.append((label, violations))
        if page.locator("h1").count() != 1:
            failures.append((label, "h1"))
        for width in (1366, 768, 360, 320):
            page.set_viewport_size({"width": width, "height": 720})
            wait_for_layout(page)
            if page.evaluate("document.body.scrollWidth > document.documentElement.clientWidth + 2"):
                failures.append((label, width, "overflow"))
    assert not failures, failures


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("origin")
    parser.add_argument("--axe", help="Path to a trusted local axe.min.js for the optional full audit")
    args = parser.parse_args()
    url = urlsplit(args.origin)
    if url.scheme != "https" or not url.hostname or url.username:
        parser.error("Use the HTTPS panel origin without credentials.")
    with sync_playwright() as api:
        browser = api.chromium.launch(headless=False)
        tab = browser.new_page(base_url=args.origin)
        tab.goto("/login")
        input("Panelde oturum açtıktan sonra Enter tuşuna basın. ")
        try:
            check_workspace(tab)
            if args.axe:
                audit_workspace(tab, args.axe)
        finally:
            browser.close()
