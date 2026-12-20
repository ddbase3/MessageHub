import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { resolve } from 'node:path';
import { pathToFileURL } from 'node:url';
import vm from 'node:vm';

// Execute the template's actual JavaScript. Only PHP's injected values, the
// DOM and the imported components are substituted by fixtures.
const templateUrl = process.argv[2]
	? pathToFileURL(resolve(process.argv[2]))
	: new URL('../../tpl/Display/MessageTemplateAdminDisplay.php', import.meta.url);
const template = await readFile(templateUrl, 'utf8');
const values = {
	rootId: 'templates-fixture',
	serviceUrl: '/templates.json',
	modularGridJsUrl: '/grid.js',
	modularDialogJsUrl: '/dialog.js',
	transferUrl: '/transfer.js',
	translations: { error: 'Fehler', add_template: 'Vorlage hinzufügen', templates_loaded: 'Vorlagen geladen.', enabled: 'Aktiviert', disabled: 'Deaktiviert', allowed_channels:'Freigegebene Kanäle', default_channels:'Standardkanäle', default_transport:'Standard für Direktversand', unrestricted_channels:'Alle verfügbaren persönlichen Kanäle', no_explicit_channels:'Keine expliziten Standardkanäle' },
	gridStrings: {},
	dialogStrings: {},
	transportOptions: [],
	"this->_['formats']": ['json', 'csv'],
	"this->_['export_fields']": ['id']
};
const script = template.match(/<script type="module">([\s\S]*?)<\/script>/)[1]
	.replace(/<\?(?:php|=)[\s\S]*?\?>/g, expression => {
		const key = expression.match(/\$(\w+(?:->_\['[^']+'\])?)/g).at(-1).slice(1);
		assert.ok(Object.hasOwn(values, key), expression);
		return JSON.stringify(values[key]);
	})
	.replaceAll('await import(', 'await fixtureImport(');

const element = () => ({
	children: [], dataset: {}, isConnected: true, textContent: '',
	appendChild(child) { this.children.push(child); return child; },
	replaceChildren() { this.children = []; this.textContent = ''; },
	addEventListener() {},
	classList: { add() {}, remove() {}, toggle() {} }
});
const root = element();
const status = element();
const target = element();
const editor = element();
editor.querySelector = () => element();
root.querySelector = selector => selector === '#messagehub-template-output' ? status : target;
const errors = [];
let initialized = false;
let destroyed = false;
const plugin = {};
const mg = {
	AjaxAdapter: class {},
	ModularGrid: class {
		constructor(container, options) {
			assert.equal(container, target);
			this.options = options;
			this.events = { on() {} };
		}
		async init() {
			try {
				const action = this.options.plugins.find(entry => entry.name === 'templateActions');
				const toolbar = action.layoutContributions()[0].render();
				assert.equal(toolbar.children[0].textContent, values.translations.add_template);
				assert.equal(toolbar.children[0].icon, 'plus-lg');
	
				const identity = this.options.columns.find(column => column.key === 'type_name');
				assert.equal(identity.render('notice'), 'file-earmark-text:notice');
				const state = this.options.columns.find(column => column.key === 'enabled_label');
				assert.equal(state.render('Enabled', { enabled: 1 }), 'Aktiviert:enabled');
				assert.equal(state.render('Disabled', { enabled: 0 }), 'Deaktiviert:disabled');
				const allowed = this.options.columns.find(column => column.key === 'allowed_transports');
				const defaults = this.options.columns.find(column => column.key === 'default_transports');
				const direct = this.options.columns.find(column => column.key === 'default_transport');
				assert.equal(allowed.render(['smtp','inapp']), 'smtp|inapp');
				assert.equal(defaults.render(['inapp']), 'inapp');
				assert.equal(allowed.render([]),'Alle verfügbaren persönlichen Kanäle');
				assert.equal(defaults.render([]),'Keine expliziten Standardkanäle');
				assert.equal(direct.visible,false);
				const languages = this.options.columns.find(column => column.key === 'languages');
				assert.equal(languages.render('de, en'), 'de|en');
				initialized = true;
			} catch (error) {
				errors.push(String(error));
				throw error;
			}
		}
		destroy() { destroyed = true; }
	},
	addControlIcon(button, icon) { button.icon = icon; return button; },
	createCellLabel(label, {icon}) { return icon + ':' + label; },
	createStatusPill(label, state) { return label + ':' + state; },
	createCellPills(items, options={}) { return items.join('|') || options.emptyText; },
	ColumnVisibilityPlugin: plugin, SearchPlugin: plugin, FiltersPlugin: plugin,
	HeaderMenuPlugin: plugin, InfoPlugin: plugin, ActionStatusPlugin: plugin,
	InfiniteScrollPlugin: plugin, RowActionsPlugin: plugin, ResetPlugin: plugin,
	SessionStoragePlugin: plugin
};
const dialog = { createStandardDialog: () => ({ init() {}, on() {}, destroy() {} }) };
const transfer = { createMessageGridTransfer: () => ({ plugins: [], pluginOptions: {}, rowActions: [] }) };
const imports = new Map([
	['https://fixture.invalid/grid.js', mg],
	['https://fixture.invalid/dialog.js', dialog],
	['https://fixture.invalid/transfer.js', transfer]
]);
const handlers = new Map();
const context = {
	AbortController, URL,
	MutationObserver: class { observe() {} disconnect() {} },
	window: {
		addEventListener(name, handler) { handlers.set(name, handler); },
		removeEventListener(name) { handlers.delete(name); }
	},
	document: {
		baseURI: 'https://fixture.invalid/',
		body: element(),
		getElementById: () => root,
		querySelector: () => ({ content: { cloneNode: () => ({ querySelector: () => editor }) } }),
		createElement: element,
		createTextNode: text => ({ textContent: text })
	},
	console: { error(...args) { errors.push(args); } },
	fixtureImport: async url => {
		assert.ok(imports.has(url), url);
		return imports.get(url);
	}
};
await vm.runInNewContext(script, context);
assert.equal(initialized, true, 'Grid must initialize, including its toolbar and status cells: ' + JSON.stringify(errors));
assert.equal(destroyed, false);
assert.equal(errors.length, 0);
assert.ok(status.children.some(child => child.textContent.includes(values.translations.templates_loaded)));
handlers.get('pagehide')();
assert.equal(destroyed, true);
console.log('Template grid initialization, create button, status cells, languages and teardown verified in JS fixture.');
