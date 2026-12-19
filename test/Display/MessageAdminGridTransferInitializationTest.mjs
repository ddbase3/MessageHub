import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import vm from 'node:vm';

const transferSource = await readFile(new URL('../../assets/message-grid-transfer.js', import.meta.url), 'utf8');
const { createMessageGridTransfer } = await import('data:text/javascript;base64,' + Buffer.from(transferSource).toString('base64'));

const cases = [
	['MessageVariantAdminDisplay', 'variant', ['edit', 'delete'], ['id', 'body_html']],
	['MessageQueueAdminDisplay', 'queue', ['cancel'], ['id', 'last_error']],
	['MessageDeliveryLogAdminDisplay', 'delivery', ['detail'], ['id', 'error_message']]
];

const element = () => ({
	children: [], dataset: {}, isConnected: true, textContent: '', handlers: {},
	appendChild(child) { this.children.push(child); return child; },
	replaceChildren() { this.children = []; this.textContent = ''; },
	addEventListener(name, handler) { this.handlers[name] = handler; },
	remove() {},
	classList: { add() {}, remove() {}, toggle() {} }
});

for (const [view, kind, actions, fields] of cases) {
	const root = element();
	const status = element();
	const target = element();
	const editor = element();
	editor.querySelector = () => element();
	root.querySelector = selector => selector.endsWith('-output') ? status : target;
	const errors = [], requests = [];
	const labels = {
		error: 'Error', add_variant: 'Add variant', process_batch: 'Process batch',
		copy_record: 'Copy record', copy_selection: 'Copy selected', clear_selection: 'Clear',
		copied: 'Copied', copy_error: 'Copy error', export_error: 'Export error',
		id: 'ID', html_body: 'HTML body', last_error: 'Last error'
	};
	const values = {
		rootId: kind, serviceUrl: '/list.json', modularGridJsUrl: '/grid.js',
		modularDialogJsUrl: '/dialog.js', transferUrl: '/transfer.js', translations: labels,
		gridStrings: { selected: 'Selected', columns: 'Columns', resetColumns: 'Reset columns' },
		dialogStrings: {}, transportFilterOptions: [], typeFilterOptions: [],
		templateOptions: [], languageOptions: [], selectedLanguage: 'de',
		"this->_['placeholders']": {},
		"this->_['formats']": ['json', 'csv'], "this->_['export_fields']": fields
	};
	let gridOptions, toolbar, destroyed = false, initialized = false, clipboard = '', reloads = 0;
	globalThis.fetch = async (endpoint, options) => {
		const payload = JSON.parse(options.body);
		requests.push(payload);
		return {
			ok: true,
			json: async () => payload.mode === 'export'
				? { ok: true, content: JSON.stringify({ rows: payload.ids.map(id => ({ id })) }) }
				: { ok: true, processed: 1, detail: { id: payload.id } }
		};
	};
	Object.defineProperty(globalThis, 'navigator', { configurable: true, value: {
		clipboard: { async writeText(value) { clipboard = value; } }
	} });
	const mg = {
		AjaxAdapter: class { constructor(options) { this.options = options; } },
		ModularGrid: class {
			constructor(container, options) {
				assert.equal(container, target);
				gridOptions = options;
				this.events = { on() {} };
			}
			getState() { return { query: { search: 'example' }, filters: { status: 'sent' }, data: { error: null } }; }
			async init() {
				const actionPlugin = gridOptions.plugins.find(entry => typeof entry.layoutContributions === 'function');
				if (actionPlugin) toolbar = actionPlugin.layoutContributions()[0].render();
				for (const column of gridOptions.columns) {
					if (column.render) column.render('sent', { language: 'de', fallback: 1, enabled: 1 });
				}
				initialized = true;
			}
			async reload() { reloads++; }
			destroy() { destroyed = true; }
		},
		addControlIcon(button, icon) { button.icon = icon; return button; },
		createStatusPill(label, state) { return label + ':' + state; },
		createCellPill: element
	};
	for (const name of ['SelectionPlugin', 'BulkActionsPlugin', 'ExportPlugin', 'ColumnVisibilityPlugin',
		'SearchPlugin', 'FiltersPlugin', 'HeaderMenuPlugin', 'InfoPlugin', 'ActionStatusPlugin',
		'InfiniteScrollPlugin', 'RowActionsPlugin', 'ResetPlugin', 'SessionStoragePlugin']) {
		mg[name] = { name };
	}
	const handlers = new Map();
	const context = {
		AbortController, URL, fetch: globalThis.fetch,
		MutationObserver: class { observe() {} disconnect() {} },
		window: {
			addEventListener(name, handler) { handlers.set(name, handler); },
			removeEventListener(name) { handlers.delete(name); }
		},
		document: {
			baseURI: 'https://fixture.invalid/', body: element(), getElementById: () => root,
			querySelector: () => ({ querySelector: () => editor }),
			createElement: element, createTextNode: text => ({ textContent: text })
		},
		console: { error(...args) { errors.push(args); } },
		fixtureImport: async url => new Map([
			['https://fixture.invalid/grid.js', mg],
			['https://fixture.invalid/transfer.js', { createMessageGridTransfer }],
			['https://fixture.invalid/dialog.js', { createStandardDialog: () => ({ init() {}, on() {}, destroy() {} }) }]
		]).get(url)
	};
	const template = await readFile(new URL('../../tpl/Display/' + view + '.php', import.meta.url), 'utf8');
	const script = template.match(/<script type="module">([\s\S]*?)<\/script>/)[1]
		.replace(/<\?(?:php|=)[\s\S]*?\?>/g, expression => {
			const key = expression.match(/\$(\w+(?:->_\['[^']+'\])?)/g).at(-1).slice(1);
			assert.ok(Object.hasOwn(values, key), expression);
			return JSON.stringify(values[key]);
		}).replaceAll('await import(', 'await fixtureImport(');
	await vm.runInNewContext(script, context);

	assert.equal(initialized, true, view + ': ' + JSON.stringify(errors));
	assert.equal(errors.length, 0, view + ': ' + JSON.stringify(errors));
	assert.equal(destroyed, false);
	for (const plugin of [mg.SelectionPlugin, mg.BulkActionsPlugin, mg.ExportPlugin, mg.ColumnVisibilityPlugin])
		assert.ok(gridOptions.plugins.includes(plugin));
	const options = gridOptions.pluginOptions;
	assert.equal(options.selection.rowIdKey, 'id');
	assert.equal(options.bulkActions.zone, 'toolbar');
	assert.equal(options.export.zone, 'toolbar');
	assert.equal(options.export.order, 100);
	assert.ok(options.reset.sections.includes('selection'));
	assert.ok(!options.sessionStorage.sections.includes('selection'));
	assert.equal(options.rowActions.headerMenu.items[0].type, 'columnVisibility');
	for (const action of actions) assert.ok(options.rowActions.items.some(item => item.key === action));
	assert.ok(options.export.fields.every(item => !!item.label));

	const copy = options.bulkActions.items.find(item => item.key === 'copy-selected-clipboard');
	assert.equal(await copy.onClick({ selectedRowIds: ['a', 'offscreen'] }), true);
	assert.deepEqual(requests.at(-1).ids, ['a', 'offscreen']);
	assert.deepEqual(JSON.parse(clipboard), [{ id: 'a' }, { id: 'offscreen' }]);
	assert.equal(await options.rowActions.items.find(item => item.key === 'copy-clipboard').onClick({ row: { id: 'b' } }), true);
	assert.deepEqual(JSON.parse(clipboard), { id: 'b' });
	let downloaded = null;
	globalThis.document = { createElement: () => ({ click() { downloaded = this.download; } }) };
	assert.equal(await options.export.onExport({
		exporter: 'csv', scope: 'selected', fields, selectedRowIds: ['a']
	}), true);
	assert.equal(requests.at(-1).format, 'csv');
	assert.equal(requests.at(-1).scope, 'selected');
	assert.equal(downloaded, (kind === 'variant' ? 'variants' : kind === 'delivery' ? 'deliveries' : 'queue') + '.csv');


	if (kind === 'variant') {
		assert.equal(toolbar.children[0].icon, 'plus-lg');
		const remove = options.rowActions.items.find(item => item.key === 'delete');
		assert.equal(remove.isVisible({ row: { fixed: true } }), false);
		assert.equal(remove.isVisible({ row: { fixed: false, fallback: 1 } }), false);
		assert.equal(remove.isVisible({ row: { fixed: false, fallback: 0 } }), true);
	} else if (kind === 'queue') {
		await toolbar.children[0].handlers.click();
		assert.deepEqual(requests.at(-1), { mode: 'process', limit: 20 });
		await options.rowActions.items.find(item => item.key === 'cancel').onClick({ row: { id: 'q1' } });
		assert.deepEqual(requests.at(-1), { mode: 'cancel', id: 'q1' });
		assert.equal(reloads, 2);
	} else {
		await options.rowActions.items.find(item => item.key === 'detail').onClick({ row: { id: 'd1' } });
		assert.deepEqual(requests.at(-1), { mode: 'detail', id: 'd1' });
	}
	handlers.get('pagehide')();
	assert.equal(destroyed, true);
	console.log(view + ': initialization, existing actions, selection, clipboard, export configuration and teardown.');
}
