import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import vm from 'node:vm';

const transferSource = await readFile(new URL('../../assets/message-grid-transfer.js', import.meta.url), 'utf8');
const { createMessageGridTransfer } = await import('data:text/javascript;base64,' + Buffer.from(transferSource).toString('base64'));

const cases = [
	['MessageVariantAdminDisplay', 'variant', ['edit', 'delete'], ['id', 'body_html'], 'type_name', 'boxes'],
	['MessageQueueAdminDisplay', 'queue', ['cancel'], ['id', 'last_error'], 'subject', 'clock'],
	['MessageDeliveryLogAdminDisplay', 'delivery', ['detail'], ['id', 'error_message'], 'subject', 'clipboard'],
	['MessageTransportAdminDisplay', 'transport', ['default', 'toggle-enabled', 'settings', 'reset-settings'], ['name', 'label', 'is_enabled', 'is_default'], 'name', 'diagram-3']
];

const element = () => ({
	children: [], dataset: {}, isConnected: true, textContent: '', handlers: {},
	appendChild(child) { this.children.push(child); return child; },
	replaceChildren() { this.children = []; this.textContent = ''; },
	addEventListener(name, handler) { this.handlers[name] = handler; },
	remove() {},
	classList: { add() {}, remove() {}, toggle() {} }
});

for (const [view, kind, actions, fields, identityKey, icon] of cases) {
	const root = element();
	const status = element();
	const target = element();
	const editor = element();
	const editorTemplate = { content: { cloneNode: () => ({ querySelector: () => editor }) } };
	editor.querySelector = () => element();
	root.querySelector = selector => selector.endsWith('-output') ? status : selector.endsWith('-template') ? editorTemplate : target;
	const errors = [], requests = [];
	const labels = {
		error: 'Error', add_variant: 'Add variant', process_batch: 'Process batch',
		copy_record: 'Copy record', copy_selection: 'Copy selected', clear_selection: 'Clear',
		copied: 'Copied', copy_error: 'Copy error', export_error: 'Export error',
		id: 'ID', html_body: 'HTML body', last_error: 'Last error', name: 'Name', label: 'Label', enabled: 'Enabled', default: 'Default'
	};
	const values = {
		rootId: kind, serviceUrl: '/list.json', modularGridJsUrl: '/grid.js',
		modularDialogJsUrl: '/dialog.js', transferUrl: '/transfer.js', translations: labels,
		gridStrings: { selected: 'Selected', columns: 'Columns', resetColumns: 'Reset columns' },
		dialogStrings: {}, schemaTranslations: {}, transportFilterOptions: [], typeFilterOptions: [],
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
				? { ok: true, content: JSON.stringify({ rows: payload.ids.map(id => ({ [kind === 'transport' ? 'name' : 'id']: id })) }) }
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
		createCellLabel(label, {icon}) { return icon + ':' + label; },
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
	const rowIdKey = kind === 'transport' ? 'name' : 'id';
	assert.equal(options.selection.rowIdKey, rowIdKey);
	assert.equal(options.bulkActions.rowIdKey, rowIdKey);
	assert.equal(gridOptions.columns.find(column => column.key === identityKey).render('record'), icon + ':record');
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
	assert.deepEqual(JSON.parse(clipboard), [{ [rowIdKey]: 'a' }, { [rowIdKey]: 'offscreen' }]);
	assert.equal(await options.rowActions.items.find(item => item.key === 'copy-clipboard').onClick({ row: { [rowIdKey]: 'b' } }), true);
	assert.deepEqual(JSON.parse(clipboard), { [rowIdKey]: 'b' });
	let downloaded = null;
	globalThis.document = { createElement: () => ({ click() { downloaded = this.download; } }) };
	assert.equal(await options.export.onExport({
		exporter: 'csv', scope: 'selected', fields, selectedRowIds: ['a']
	}), true);
	assert.equal(requests.at(-1).format, 'csv');
	assert.equal(requests.at(-1).scope, 'selected');
	assert.equal(downloaded, (kind === 'variant' ? 'variants' : kind === 'delivery' ? 'deliveries' : kind === 'transport' ? 'transports' : 'queue') + '.csv');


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
	} else if (kind === 'transport') {
		assert.deepEqual(Array.from(options.export.fields, item => item.key), fields);
		await options.rowActions.items.find(item => item.key === 'default').onClick({ row: { name: 'smtp' } });
		assert.deepEqual(requests.at(-1), { mode: 'save-default', default_transport: 'smtp' });
		assert.equal(reloads, 1);
	} else {
		await options.rowActions.items.find(item => item.key === 'detail').onClick({ row: { id: 'd1' } });
		assert.deepEqual(requests.at(-1), { mode: 'detail', id: 'd1' });
	}
	handlers.get('pagehide')();
	assert.equal(destroyed, true);
	console.log(view + ': initialization, existing actions, selection, clipboard, export configuration and teardown.');
}

// Execute the actual mailing module and verify its complete action contribution.
const mailingSource = await readFile(new URL('../../assets/mailing-admin.js', import.meta.url), 'utf8');
const transferUrl = 'data:text/javascript;base64,' + Buffer.from(transferSource).toString('base64');
const { mountMailings } = await import('data:text/javascript;base64,' +
	Buffer.from(mailingSource.replace('./message-grid-transfer.js', transferUrl)).toString('base64'));
const status = element();
const target = element();
const root = element();
root.id = 'mailing-fixture';
root.querySelector = selector => selector === '[data-status]' ? status : target;
let selectedUser = '';
const canonicalRow = {
	querySelector(selector) {
		if (selector === '[data-audience-kind]') return {value:'user'};
		if (selector === '[data-audience-json]') return {value:'{}'};
		return {value:selectedUser};
	},
	querySelectorAll() { return []; }
};
const mailingElement = () => ({
	...element(),
	append(...items) {this.children.push(...items);},
	querySelectorAll(selector) {return this.innerHTML === 'user-editor' && selector.includes('data-audience-row') ? [canonicalRow] : [];}
});
globalThis.document = { body: element(), createElement: mailingElement };
let mailingDialogButtons, mailingDialogStatus, onClose, reloadCount=0;
const mailingRequests = [];
globalThis.fetch = async (endpoint, options) => {
	const payload = JSON.parse(options.body);
	mailingRequests.push(payload);
	const data = payload.mode === 'select_user' ? {editor:'user-editor'} :
		payload.mode === 'preview' ? {subject:'Subject',body:'Body',attachments:[],reason:'eligible'} : {};
	return {ok:true,json:async()=>({ok:true,...data})};
};
const handlers = new Map();
globalThis.window = {
	BASE3AudienceEditor:{bindAll(){},unbindAll(){}},
	addEventListener(name, handler) { handlers.set(name, handler); },
	removeEventListener(name) { handlers.delete(name); }
};
globalThis.MutationObserver = class { observe() {} disconnect() {} };
let mailingOptions, mailingDestroyed = false;
const mg = {
	ModularGrid: class {
		constructor(container, options) { assert.equal(container, target); mailingOptions = options; this.events = { on() {} }; }
		async init() {}
		async reload() {reloadCount++;}
		destroy() { mailingDestroyed = true; }
	},
	AjaxAdapter: class {},
	createCellLabel(value, { icon }) { return icon + ':' + value; },
	createStatusPill(value, state) { return [value,state]; },
	createCellPills(value, opts) { return {value,opts}; },
	SelectionPlugin: {}, BulkActionsPlugin: {}, ExportPlugin: {}
};
const mailingFields = ['id','label','description','plugin','enabled','policy','policy_data_text','audience','last','status'];
const labels = Object.fromEntries([...mailingFields, 'edit','enable','disable','recipients','preview','run','disabled','none_label','copy_record'].map(key => [key, key]));
await mountMailings(root, {
	mg, md: { createStandardDialog: () => ({
		init() {}, on(event, handler) { if(event==='afterClose') onClose=handler; }, destroy() {},
		execute(command,value) {
			if(command==='setButtons') mailingDialogButtons=value;
			if(command==='setStatus') mailingDialogStatus=value;
		},
		open() {}, close() {onClose();}
	}) },
	schema: {}, endpoint: '/mailing.json', csrf: 'token', labels,
	strings: {}, dialogStrings: {}, formats: ['json','csv'], exportKeys: mailingFields
});
assert.equal(mailingOptions.columns.find(column => column.key === 'id').render('demo'), 'calendar3:demo');
const mailingColumn = key => mailingOptions.columns.find(column => column.key === key);
assert.deepEqual(mailingColumn('enabled').render(1), ['enabled','enabled']);
assert.deepEqual(mailingColumn('enabled').render(0), ['disabled','disabled']);
assert.deepEqual(mailingColumn('audience').render(['Group: development','Role: Editor [4]']), {value:['Group: development','Role: Editor [4]'],opts:{emptyText:'none_label'}});
assert.deepEqual(mailingColumn('audience').render([]), {value:[],opts:{emptyText:'none_label'}});
assert.equal(mailingColumn('last').label, 'last');
assert.equal(mailingColumn('last').render(null), 'none_label');
const policyCell = mailingColumn('policy').render('dailywindowjobpolicy', {
	policy_label:'Tägliches Zeitfenster',policy_data_text:'Anfang: 10:00; Ende: 12:00'
});
assert.deepEqual(policyCell.children.map(child=>child.textContent), ['Tägliches Zeitfenster','Anfang: 10:00; Ende: 12:00']);
assert.equal(mailingColumn('policy_data_text'),undefined);
const actions = mailingOptions.pluginOptions.rowActions.items;
assert.deepEqual(Object.fromEntries(actions.map(action => [action.key, action.icon])), {
	edit: 'pencil', enable: 'check-circle-fill', disable: 'pause-circle-fill', recipients: 'person',
	preview: 'eye', run: 'play', 'copy-clipboard': 'copy'
});
assert.equal(actions.find(action => action.key === 'enable').isVisible({row:{enabled:0}}), true);
assert.equal(actions.find(action => action.key === 'enable').isVisible({row:{enabled:1}}), false);
assert.equal(actions.find(action => action.key === 'disable').isVisible({row:{enabled:1}}), true);
assert.equal(actions.find(action => action.key === 'disable').isVisible({row:{enabled:0}}), false);
await actions.find(action => action.key === 'preview').onClick({row:{id:'demo'}});
assert.equal(mailingRequests.at(-1).mode,'select_user');
await mailingDialogButtons[0].action();
assert.equal(mailingRequests.length,1);
assert.equal(mailingDialogStatus.type,'error');
selectedUser='42';
await mailingDialogButtons[0].action();
assert.deepEqual(mailingRequests.at(-1),{mode:'preview',id:'demo',csrf:'token',user:'42'});
await mailingDialogButtons[0].action();
assert.deepEqual(mailingRequests.at(-1),{mode:'test',id:'demo',csrf:'token',user:'42'});
assert.equal(reloadCount,1);
handlers.get('pagehide')();
assert.equal(mailingDestroyed, true);
console.log('Mailings: primary record icon and every enabled/disabled row action icon verified.');
