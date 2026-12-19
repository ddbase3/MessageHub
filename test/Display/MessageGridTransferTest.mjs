import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';

// Import the deployed module without changing the project's JS module configuration.
const source = await readFile(new URL('../../assets/message-grid-transfer.js', import.meta.url), 'utf8');
const { createMessageGridTransfer } = await import('data:text/javascript;base64,' + Buffer.from(source).toString('base64'));

const mg = { SelectionPlugin: {}, BulkActionsPlugin: {}, ExportPlugin: {} };
const labels = {
	copy_record: 'Copy record', copy_selection: 'Copy selected', clear_selection: 'Clear',
	copied: 'Copied', copy_error: 'Copy error', export_error: 'Export error'
};
const strings = { selected: 'Selected' };
const status = { textContent: '' };
const controller = new AbortController();
const calls = [];
let clipboard = '';
let deny = false;
let clipboardDenied = false;
Object.defineProperty(globalThis, 'navigator', { configurable: true, value: {
	clipboard: { async writeText(value) {
		if (clipboardDenied) throw new Error();
		clipboard = value;
	} }
} });
globalThis.fetch = async (endpoint, options) => {
	const payload = JSON.parse(options.body);
	calls.push({ endpoint, payload, options });
	const rows = payload.ids.map(id => ({ id, label: id }));
	return { ok: !deny, json: async () => ({ ok: !deny, content: JSON.stringify({ rows }) }) };
};

const configuration = {
	mg, endpoint: '/templates.json', getState: () => ({ query: { search: 'active' }, filters: { enabled: '1' } }),
	signal: controller.signal, status, filename: 'templates', formats: ['json', 'csv'],
	exportKeys: ['id', 'label'], fieldNames: {}, labels, strings
};
const transfer = createMessageGridTransfer(configuration);
assert.deepEqual(transfer.plugins, [mg.SelectionPlugin, mg.BulkActionsPlugin, mg.ExportPlugin]);
const copy = transfer.pluginOptions.bulkActions.items[0];
assert.equal(copy.requiresLoadedRows, false);
assert.equal(transfer.pluginOptions.selection.showSummary, false);
assert.equal(transfer.pluginOptions.bulkActions.items[1].command, 'clearSelection');
assert.equal(await copy.onClick({ selectedRowIds: ['a', 'offscreen'] }), true);
assert.deepEqual(calls.at(-1).payload.ids, ['a', 'offscreen']);
assert.equal(calls.at(-1).payload.scope, 'selected');
assert.deepEqual(JSON.parse(clipboard), [{ id: 'a', label: 'a' }, { id: 'offscreen', label: 'offscreen' }]);
assert.equal(status.textContent, labels.copied);

assert.equal(await transfer.rowActions[0].onClick({ row: { id: 'b' } }), true);
assert.deepEqual(JSON.parse(clipboard), { id: 'b', label: 'b' });

deny = true;
assert.equal(await copy.onClick({ selectedRowIds: ['denied'] }), false);
assert.equal(status.textContent, labels.copy_error);
assert.deepEqual(JSON.parse(clipboard), { id: 'b', label: 'b' });
deny = false;
clipboardDenied = true;
assert.equal(await copy.onClick({ selectedRowIds: ['a'] }), false);
assert.equal(status.textContent, labels.copy_error);
clipboardDenied = false;

const noExporter = createMessageGridTransfer({ ...configuration, formats: [] });
assert.deepEqual(noExporter.plugins, []);
assert.deepEqual(noExporter.rowActions, []);
controller.abort();
assert.equal(await copy.onClick({ selectedRowIds: ['a'] }), false);
assert.deepEqual(JSON.parse(clipboard), { id: 'b', label: 'b' });
console.log('MessageHub transfer: bulk IDs, single row, rejection, clipboard failure, missing exporter, abort.');
