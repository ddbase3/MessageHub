from pathlib import Path
import os, subprocess, json
from urllib.parse import urlparse, parse_qs
from playwright.sync_api import sync_playwright, expect

root = Path(__file__).resolve().parents[4]
def render(mode, view="templates"):
	return subprocess.check_output([os.getenv('PHP_BIN','php'),str(Path(__file__).with_name('MessageHubGridBrowserFixture.php')),mode,view],text=True)

def test_message_templates_tab():
	host = render('tab')
	view = render('de')
	errors, calls, posts = [], [], []
	mode = "templates"
	def respond(route):
		url = urlparse(route.request.url)
		if url.path == '/':
			return route.fulfill(content_type='text/html; charset=utf-8',body=host)
		if url.path == '/tabs/messaging':
			return route.fulfill(content_type='text/html; charset=utf-8',body=view)
		if url.path == '/tabs/other':
			return route.fulfill(content_type='text/html; charset=utf-8',body='other')
		if url.path == '/messages.json':
			if mode in ('variant','transport','template'):
				payload = route.request.post_data_json
				if payload.get('mode') == 'save':
					posts.append(payload)
				return route.fulfill(json={'ok':True,'total':1,'data':[dict(id='demo',name='smtp',type_name='demo',
					label='Demo',template_id='demo',language='de',subject='Test',enabled=0,is_enabled=1,default_transport='smtp')]})
			if mode == 'templates':
				payload = route.request.post_data_json
				rows = [dict(id=str(n),type_name='notice'+str(n),label='Demo',description='Demo',
					languages='de, en',parameters='name',enabled=1,default_transport='smtp',fixed=True) for n in range(110)]
				if payload.get('mode') == 'export':
					posts.append(payload)
					return route.fulfill(json={'ok':True,'content':json.dumps({'rows':[r for r in rows if r['id'] in payload['ids']]})})
				calls.append(payload)
				rows = [r for r in rows if payload.get('search','') in r['type_name']]
				pos = (int(payload.get('page',1))-1)*50
				return route.fulfill(json={'ok':True,'data':rows[pos:pos+50],'total':len(rows)})
			if route.request.method == 'POST':
				posts.append(route.request.post_data_json)
				return route.fulfill(json={'ok':True,'message':{'subject':'Subject','body_text':'<b>secure</b> https://fixture.invalid/view'}})
			return route.fulfill(json={'ok':True,'unread':1,'total':1,'data':[dict(id='uid',label='Testcase',subject='Testcase',type_name='demo',received_at='2026',read_at=None,archived=0,channels=['inapp','smtp'],custom=False,selected=['inapp'],defaults=['inapp'])]})
		path = (root/url.path.lstrip('/')).resolve()
		if (path.is_relative_to(root/'plugin/ClientStack/assets') or path.is_relative_to(root/'plugin/MessageHub/assets')) and path.is_file():
			return route.fulfill(path=path)
		return route.abort()
	with sync_playwright() as pw:
		browser = pw.chromium.launch(executable_path=os.getenv('CHROMIUM','/usr/bin/chromium'), args=['--no-sandbox'])
		page = browser.new_page(permissions=['clipboard-read', 'clipboard-write'])
		page.set_default_timeout(4000)
		page.on('pageerror',lambda error: errors.append(str(error)))
		page.route('https://fixture.invalid/**',respond)
		page.goto('https://fixture.invalid/')
		for _ in range(2):
			page.locator('a[data-base3-tab-target=messaging]').first.click()
			page.get_by_text('notice0',exact=True).first.wait_for()
			assert page.locator('#messagehub-template-grid table:visible').count() == 1
			header = page.locator('#messagehub-template-grid thead input[type=checkbox]').first
			header.check()
			assert header.is_checked()
			page.get_by_text('Auswahl kopieren', exact=True).click()
			page.wait_for_function("async () => { try { return JSON.parse(await navigator.clipboard.readText()).length === 50; } catch { return false; } }")
			assert len(posts[-1]['ids']) == 50
			page.locator('thead .mg-row-actions-trigger').first.click()
			page.locator('.mg-row-actions-header-section').get_by_label('Standardsprachen', exact=True).check()
			page.locator('thead .mg-row-actions-trigger').first.click()
			page.locator('thead').get_by_text('Standardsprachen', exact=True).wait_for()
			page.locator('.mg-table-scroll:visible').first.evaluate('node => { node.scrollTop = node.scrollHeight; }')
			page.get_by_text('notice50',exact=True).first.wait_for()
			expect(header).to_have_attribute('aria-checked', 'mixed')
			page.get_by_text('Auswahl aufheben',exact=True).first.click()
			assert not header.is_checked()
			page.locator('tbody .mg-row-actions-trigger').first.click()
			page.get_by_text('In Zwischenablage kopieren', exact=True).click()
			page.wait_for_function("async () => { try { return JSON.parse(await navigator.clipboard.readText()).id === '0'; } catch { return false; } }")
			page.locator('#messagehub-template-grid input[type=search]:visible').first.fill('notice101')
			page.get_by_text('notice101',exact=True).first.wait_for()
			page.locator('#messagehub-template-grid input[type=search]:visible').first.fill('')
			page.get_by_text('notice0',exact=True).first.wait_for()
			page.locator('a[data-base3-tab-target=other]').first.click()
		for mode in ['preferences','inbox']:
			view = render('de', mode)
			page.locator('a[data-base3-tab-target=messaging]').first.click()
			page.get_by_text('Testcase',exact=True).first.wait_for()
			page.locator('tbody .mg-row-actions-trigger').first.click()
			page.locator('.mg-row-action-button:visible').first.click()
			if mode == 'preferences':
				page.get_by_label('SMTP',exact=True).check()
				page.get_by_text('Speichern',exact=True).last.click()
				page.wait_for_timeout(200)
				assert posts[-1] == dict(mode='save',id='uid',channels=['inapp','smtp'],csrf='demo'), posts
				page.locator('tbody .mg-row-actions-trigger').first.click()
				page.locator('.mg-row-action-button:visible').first.click()
				page.get_by_label('Messenger',exact=True).uncheck()
				assert page.get_by_label('Keine Benachrichtigung').is_checked()
				page.get_by_text('Speichern',exact=True).last.click()
				page.wait_for_timeout(200)
				assert posts[-1] == dict(mode='save',id='uid',channels=[],csrf='demo'), posts
			else:
				page.locator('a[href="https://fixture.invalid/view"]').wait_for()
				assert '<b>secure</b>' in page.locator('body').inner_text()
				assert posts[-1]['mode'] == 'open'
			page.locator('a[data-base3-tab-target=other]').first.click(force=True)
		for mode in ['template','variant','transport']:
			host = render('de', mode)
			page.goto('https://fixture.invalid/')
			page.locator('tbody .mg-row-actions-trigger').first.click()
			if mode == 'transport':
				assert page.locator('.mg-row-action-button:visible svg').count() == 4
				continue
			page.locator('.mg-row-action-button:visible').first.click()
			enabled = page.locator('#messagehub-' + mode + '-enabled')
			enabled.wait_for()
			assert not enabled.is_checked()
			enabled.check()
			if mode == 'template':
				allow = page.get_by_label('Freigeben Messenger', exact=True)
				standard = page.get_by_label('Standard Messenger', exact=True)
				assert standard.is_enabled() and not allow.is_checked()
				standard.check()
				assert allow.is_checked()
				allow.uncheck()
				assert not standard.is_checked()
				allow.check()
				assert standard.is_checked()
				page.get_by_label('Freigeben SMTP', exact=True).check()
				assert not page.get_by_label('Standard SMTP', exact=True).is_checked()
				assert page.locator('.messagehub-channel small').inner_text() == 'Deaktiviert'
				fields = page.locator('.messagehub-delivery-row > *')
				assert fields.count() == 2
				assert abs(fields.first.bounding_box()['height'] - fields.last.bounding_box()['height']) < 2
			else:
				fallback = page.locator('#messagehub-variant-fallback')
				assert not fallback.is_checked()
				fallback.check()
				left = page.locator('.messagehub-variant-flags').bounding_box()
				right = page.locator('[data-placeholders]').bounding_box()
				assert abs(left['y'] - right['y']) < 2 and left['x'] < right['x']
				subject = page.locator('#messagehub-variant-subject').bounding_box()
				assert abs(subject['width'] - page.locator('.messagehub-variant-options').bounding_box()['width']) < 2
				assert page.locator('[data-placeholders] code').inner_text() == '{{user_name}}'
				assert page.locator('[data-placeholders] dd').inner_text() == 'Name <b>Test</b>'
			page.get_by_text('Speichern', exact=True).last.click()
			page.wait_for_timeout(200)
			assert posts[-1]['enabled'] == '1', posts
			if mode == 'template':
				assert posts[-1]['allowed_transports'] == ['smtp', 'inapp']
				assert posts[-1]['default_transports'] == ['inapp']
				assert posts[-1]['default_transport'] == 'smtp'
			if mode == 'variant':
				assert posts[-1]['fallback'] == '1'
				page.get_by_text('Variante hinzufügen',exact=True).first.click()
				assert not fallback.is_checked()
				selector = page.locator('#messagehub-variant-template-id')
				selector.select_option('other')
				assert page.locator('[data-placeholders]').is_hidden()
				selector.select_option('demo')
				assert page.locator('[data-placeholders] code').is_visible()
		host = render('de', 'demo')
		page.goto('https://fixture.invalid/')
		left = page.locator('.messagehub-demo-form').bounding_box()['x']
		for key in ['personal','document']:
			control = page.locator('#messagehub-demo-' + key)
			box = control.bounding_box()
			assert abs(box['x'] - left) < 2 and box['width'] < 24 and box['height'] < 24, box
			control.check()
			assert control.is_checked()
		assert not errors, errors
		assert any(int(a.get('page', 0)) == 2 for a in calls)
		browser.close()

def test_messenger_row_action_icons():
	# Use the actual TabControl and PHP-rendered Messenger with the same shared
	# asset pipeline as the other browser regression. Only HTTP data is a fixture.
	posts, errors = [], []
	state = {'read_at': None, 'archived': 0}
	def respond(route):
		url = urlparse(route.request.url)
		if url.path == '/':
			return route.fulfill(content_type='text/html; charset=utf-8', body=render('tab'))
		if url.path == '/tabs/messaging':
			return route.fulfill(content_type='text/html; charset=utf-8', body=render('de', 'inbox'))
		if url.path == '/tabs/other':
			return route.fulfill(content_type='text/html; charset=utf-8', body='other')
		if url.path == '/messages.json':
			if route.request.method == 'POST':
				data = route.request.post_data_json
				posts.append(data)
				if data['mode'] in ('read', 'open'):
					state['read_at'] = '2026-12-18'
				elif data['mode'] == 'unread':
					state['read_at'] = None
				elif data['mode'] in ('archive', 'restore'):
					state['archived'] = int(data['mode'] == 'archive')
				return route.fulfill(json={'ok': True})
			folder = parse_qs(url.query).get('filters[folder]', [''])[0]
			visible = bool(state['archived']) == (folder == 'archive')
			rows = [dict(id='uid', subject='Testcase', type_name='demo', received_at='2026', **state)] if visible else []
			return route.fulfill(json={'ok': True, 'unread': int(not state['read_at'] and not state['archived']),
				'total': len(rows), 'data': rows})
		path = (root / url.path.lstrip('/')).resolve()
		if (path.is_relative_to(root / 'plugin/ClientStack/assets') or path.is_relative_to(root / 'plugin/MessageHub/assets')) and path.is_file():
			return route.fulfill(path=path)
		return route.abort()

	with sync_playwright() as pw:
		browser = pw.chromium.launch(executable_path=os.getenv('CHROMIUM', '/usr/bin/chromium'), args=['--no-sandbox'])
		page = browser.new_page()
		page.set_default_timeout(4000)
		page.on('pageerror', lambda error: errors.append(str(error)))
		page.route('https://fixture.invalid/**', respond)
		page.goto('https://fixture.invalid/')

		def action(label, icon, key):
			page.locator('tbody .mg-row-actions-trigger').first.click()
			menu = page.locator('.mg-row-action-button:visible')
			assert menu.count() == menu.locator('svg.mg-icon[aria-hidden=true]').count()
			button = menu.filter(has_text=label)
			expect(button).to_have_count(1)
			svg = button.locator('svg.mg-icon')
			expect(svg).to_be_visible()
			assert svg.evaluate('async (node, name) => { const mg = await import("/plugin/ClientStack/assets/modulargrid/index.js"); return node.outerHTML === mg.createIcon(name).outerHTML; }', icon)
			with page.expect_response(lambda response: '/messages.json?' in response.url and response.request.method == 'GET'):
				button.click()
			assert posts[-1] == {'csrf': 'demo', 'mode': key, 'id': 'uid'}

		for _ in range(10):
			state.update(read_at=None, archived=0)
			page.locator('a[data-base3-tab-target=messaging]').first.click()
			page.get_by_text('Testcase', exact=True).wait_for()
			action('Gelesen', 'check-lg', 'read')
			expect(page.locator('tbody').get_by_text('Gelesen', exact=True)).to_be_visible()
			action('Ungelesen', 'eye-slash', 'unread')
			expect(page.locator('tbody').get_by_text('Ungelesen', exact=True)).to_be_visible()
			action('Archivieren', 'folder', 'archive')
			expect(page.get_by_text('Testcase', exact=True)).to_have_count(0)
			page.locator('[data-grid] select').filter(has=page.locator('option[value="archive"]')).select_option('archive')
			page.get_by_text('Testcase', exact=True).wait_for()
			action('Wiederherstellen', 'arrow-counterclockwise', 'restore')
			expect(page.get_by_text('Testcase', exact=True)).to_have_count(0)
			page.locator('a[data-base3-tab-target=other]').first.click()
			expect(page.locator('[data-grid]')).to_have_count(0)
		assert not errors, errors
		browser.close()

def test_admin_grid_transfers():
	# Use the actual PHP views, TabControl and ClientStack plugins. Only the HTTP data is a fixture.
	host = render('tab')
	view = ''
	posts, errors = [], []
	rows = [dict(id=str(n), type_name='demo', subject='Entry '+str(n),
		template_id='demo', language='de', enabled=1, fallback=0, status='sent',
		created_at='2026-12-19', transport_name='smtp', attempts=1) for n in range(2)]

	def respond(route):
		url = urlparse(route.request.url)
		if url.path == '/':
			return route.fulfill(content_type='text/html; charset=utf-8', body=host)
		if url.path == '/tabs/messaging':
			return route.fulfill(content_type='text/html; charset=utf-8', body=view)
		if url.path == '/tabs/other':
			return route.fulfill(content_type='text/html; charset=utf-8', body='other')
		if url.path == '/messages.json':
			payload = route.request.post_data_json
			if payload['mode'] == 'export':
				posts.append(payload)
				return route.fulfill(json={'ok': True, 'content': json.dumps({'rows': [
					{'id': row['id']} for row in rows if row['id'] in payload['ids']
				]})})
			return route.fulfill(json={'ok': True, 'total': len(rows), 'data': rows})
		path = (root / url.path.lstrip('/')).resolve()
		if (path.is_relative_to(root / 'plugin/ClientStack/assets') or
			path.is_relative_to(root / 'plugin/MessageHub/assets')) and path.is_file():
			return route.fulfill(path=path)
		return route.abort()

	with sync_playwright() as pw:
		browser = pw.chromium.launch(executable_path=os.getenv('CHROMIUM', '/usr/bin/chromium'), args=['--no-sandbox'])
		page = browser.new_page(permissions=['clipboard-read', 'clipboard-write'], accept_downloads=True)
		page.set_default_timeout(4000)
		page.on('pageerror', lambda error: errors.append(str(error)))
		page.route('https://fixture.invalid/**', respond)
		page.goto('https://fixture.invalid/')
		for mode, filename in [('variant', 'variants'), ('queue', 'queue'), ('delivery', 'deliveries')]:
			view = render('de', mode)
			for _ in range(2):
				page.locator('a[data-base3-tab-target=messaging]').first.click()
				page.get_by_text('Entry 0', exact=True).wait_for()
				grid = page.locator('#messagehub-' + mode + '-grid')
				header = grid.locator('thead input[type=checkbox]').first
				assert not header.is_checked()
				header.check()
				with page.expect_response(lambda response: response.request.method == 'POST'
					and response.request.post_data_json.get('mode') == 'export'):
					grid.get_by_text('Auswahl kopieren', exact=True).click()
				page.wait_for_function("async () => { try { return JSON.parse(await navigator.clipboard.readText()).length === 2; } catch { return false; } }")
				assert posts[-1]['ids'] == ['0', '1']
				grid.locator('thead .mg-row-actions-trigger').first.click()
				grid.locator('.mg-row-actions-header-section').get_by_label('ID', exact=True).check()
				grid.locator('thead .mg-row-actions-trigger').first.click()
				expect(grid.locator('thead').get_by_text('ID', exact=True)).to_be_visible()
				grid.locator('.mg-export-button').click()
				with page.expect_download() as downloaded:
					grid.locator('.mg-export-run-button').click()
				assert downloaded.value.suggested_filename == filename + '.json'
				grid.get_by_text('Auswahl aufheben', exact=True).click()
				assert not header.is_checked()
				grid.locator('tbody .mg-row-actions-trigger').first.click()
				grid.get_by_text('In Zwischenablage kopieren', exact=True).click()
				page.wait_for_function("async () => { try { return JSON.parse(await navigator.clipboard.readText()).id === '0'; } catch { return false; } }")
				page.locator('a[data-base3-tab-target=other]').first.click()
				expect(grid).to_have_count(0)
		assert not errors, errors
		browser.close()


if __name__ == '__main__':
	test_message_templates_tab()
	test_messenger_row_action_icons()
	test_admin_grid_transfers()
