<?php declare(strict_types=1);

/***********************************************************************
 * This file is part of MessageHub for BASE3 Framework.
 *
 * MessageHub implements queue-based messaging for BASE3 applications.
 * It manages templates, retries, deliveries and transport discovery.
 * Transport-neutral contracts are defined by MessagingFoundation.
 *
 * Developed by Daniel Dahme
 * Licensed under GPL-3.0-or-later
 * https://www.gnu.org/licenses/gpl-3.0.en.html
 *
 * https://base3.de/v/messagehub
 * https://github.com/ddbase3/MessageHub
 **********************************************************************/

$resolve = $this->_['resolve'];
$modularGridCssUrl = (string) $resolve('plugin/ClientStack/assets/modulargrid/styles/modulargrid.css');
$modularGridJsUrl = (string) $resolve('plugin/ClientStack/assets/modulargrid/index.js');
$serviceUrl = (string) $this->_['service'];
$rootId = 'messagehub_queue_' . bin2hex(random_bytes(8));
$transferUrl = (string)$resolve('plugin/MessageHub/assets/message-grid-transfer.js');
$json = static fn($value): string => json_encode(
	$value,
	JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_THROW_ON_ERROR
);
$transportFilterOptions = is_array($this->_['transport_filter_options'] ?? null) ? $this->_['transport_filter_options'] : [];
$typeFilterOptions = is_array($this->_['type_filter_options'] ?? null) ? $this->_['type_filter_options'] : [];
$translations = is_array($this->_['translations'] ?? null) ? $this->_['translations'] : [];
$gridStrings = is_array($this->_['grid_strings'] ?? null) ? $this->_['grid_strings'] : [];
$e = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$t = static fn(string $key, string $fallback): string => trim((string)($translations[$key] ?? '')) !== ''
	? (string)$translations[$key]
	: $fallback;
?>
<link rel="stylesheet" href="<?php echo htmlspecialchars($modularGridCssUrl, ENT_QUOTES); ?>" />
<style>
	.messagehub-main { --mg-table-max-height: 580px; --mg-table-max-height-narrow: 580px; }


	.messagehub-shell { max-width: 1700px; }
	.messagehub-shell h1 { margin: 0 0 8px 0; font-size: 24px; line-height: 1.2; font-weight: 600; }
	.messagehub-shell p { margin: 0 0 12px 0; color: #555; max-width: 1200px; line-height: 1.45; }
	.messagehub-top-actions { display: inline-flex; align-items: center; gap: 8px; flex: 0 0 auto; }
	.messagehub-button { appearance: none; border: 1px solid #cfcfcf; border-radius: 4px; background: #fff; color: #222; cursor: pointer; font: inherit; font-size: 13px; line-height: 1.3; min-height: 28px; padding: 4px 10px; white-space: nowrap; }
	.messagehub-button:hover { background: #f5f5f5; }
	.messagehub-button-primary { background: #2f5d91; border-color: #2f5d91; color: #fff; }
	.messagehub-button-primary:hover { background: #284f7c; }
	.messagehub-button-danger { border-color: #c8a2a2; color: #8a1f1f; }
	.messagehub-button-danger:hover { background: #fff0f0; }
	.messagehub-cell-stack { display: grid; gap: 2px; min-width: 0; }
	.messagehub-cell-main { font-weight: 600; color: #222; min-width: 0; overflow-wrap: anywhere; }
	.messagehub-cell-sub { font-size: 12px; color: #666; min-width: 0; overflow-wrap: anywhere; }
	.messagehub-value { margin: 0; max-height: 120px; overflow: auto; color: #333; font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", "Courier New", monospace; font-size: 12px; line-height: 1.45; white-space: pre-wrap; word-break: break-word; }




</style>
<div class="messagehub-shell" id="<?= $e($rootId) ?>">
	<h1><?php echo $e($t('title', 'Message queue')); ?></h1>
	<p><?php echo $e($t('lead', 'Queued, retrying, processing and failed messages.')); ?></p>
	<div class="messagehub-grid">
		<div id="messagehub-queue-grid"></div>
		<div id="messagehub-queue-output" class="messagehub-output mg-action-status" role="status"></div>
	</div>
</div>
<script type="module">
(async function() {
	const root = document.getElementById(<?= $json($rootId) ?>);
	if (!root || root.dataset.ready) return;
	root.dataset.ready = "1";
	const ENDPOINT_URL = <?php echo json_encode($serviceUrl, JSON_UNESCAPED_SLASHES); ?>;
	const MODULAR_GRID_URL = <?php echo json_encode($modularGridJsUrl, JSON_UNESCAPED_SLASHES); ?>;
	const I18N = <?php echo json_encode($translations, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
	const GRID_STRINGS = <?php echo json_encode($gridStrings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
	let grid = null;
	const formats = <?= $json($this->_['formats']) ?>;
	const exportKeys = <?= $json($this->_['export_fields']) ?>;
	const status = root.querySelector('#messagehub-queue-output');
	const lifetime = new AbortController();
	const destroy = () => {
		if (lifetime.signal.aborted) return;
		lifetime.abort();
		observer.disconnect();
		window.removeEventListener('pagehide', destroy);
		grid?.destroy();
	};
	const observer = new MutationObserver(() => { if (!root.isConnected) destroy(); });
	observer.observe(document.body, { childList: true, subtree: true });
	window.addEventListener('pagehide', destroy, { once: true });
	try {
		const TRANSPORT_FILTER_OPTIONS = [{ value: '', label: tr('all_transports', 'All transports') }, ...<?php echo json_encode(
			$transportFilterOptions,
			JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
		); ?>];
		const TYPE_FILTER_OPTIONS = [{ value: '', label: tr('all_types', 'All types') }, ...<?php echo json_encode(
			$typeFilterOptions,
			JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
		); ?>];
		function tr(key, fallback, replacements = {}) { let text = String(I18N[key] || fallback || key); Object.entries(replacements).forEach(([name, value]) => { text = text.split('{' + name + '}').join(String(value)); }); return text; }
		function getText(value, placeholder = '-') { if(value === null || value === undefined || value === '') { return placeholder; } return String(value); }
		function setLog(message) { const element = status; if(!element) { return; } element.replaceChildren(); const label = document.createElement('strong'); label.textContent = tr('last_action', 'Last action:'); element.appendChild(label); element.appendChild(document.createTextNode(' ' + getText(message, tr('none_label', 'None')))); }
		function statusLabel(value) { const key = getText(value, '').toLowerCase(); return ({ queued: tr('status_queued', 'Queued'), retry_wait: tr('status_retry_wait', 'Retry wait'), processing: tr('status_processing', 'Processing'), sent: tr('status_sent', 'Sent'), failed: tr('status_failed', 'Failed'), cancelled: tr('status_cancelled', 'Cancelled') })[key] || getText(value); }
		function statusPill(value) { return createStatusPill(statusLabel(value), value); }
		function buildFilterPayload(filters) { const result = {}; Object.entries(filters || {}).forEach(([key, value]) => { if(value !== '' && value !== null && value !== undefined) { result[key] = value; } }); return result; }
		async function postJson(payload) { const response = await fetch(ENDPOINT_URL, { method: 'POST', credentials: 'same-origin', cache: 'no-store', signal: lifetime.signal, headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) }); return response.json(); }

		async function refreshGrid() {
			if (grid && !lifetime.signal.aborted) await grid.reload({ page: 1 });
		}


		function createQueueActionsPlugin() {
			return {
				name: 'messageQueueActions',
				layoutContributions() {
					return [{
						zone: 'toolbar',
						order: 5,
						render() {
							const wrapper = document.createElement('div');
							wrapper.className = 'mg-inline-buttons';
							const processButton = document.createElement('button');
							processButton.type = 'button';
							processButton.className = 'mg-button messagehub-button-primary';
							processButton.textContent = tr('process_batch', 'Process batch');
							processButton.addEventListener('click', async () => {
								const response = await postJson({ mode: 'process', limit: 20 });
								await refreshGrid();
								setLog(tr('processed_queued_messages', 'Processed {count} queued messages.', { count: response.processed || 0 }));
							});
							wrapper.appendChild(modularGridModule.addControlIcon(processButton, 'play'));
							return wrapper;
						}
					}];
				}
			};
		}

		const modularGridModule = await import(new URL(MODULAR_GRID_URL, document.baseURI).href);
		const { createMessageGridTransfer } = await import(new URL(<?= $json($transferUrl) ?>, document.baseURI).href);
		if (!root.isConnected) destroy();
		if (lifetime.signal.aborted) return;
		const transfer = createMessageGridTransfer({
			mg: modularGridModule, endpoint: ENDPOINT_URL, getState: () => grid.getState(),
			signal: lifetime.signal, status, filename: 'queue', formats, exportKeys,
			fieldNames: { created_at: I18N.created, type_name: I18N.type, transport_name: I18N.transport },
			labels: I18N, strings: GRID_STRINGS
		});
		const { createStatusPill, AjaxAdapter, ColumnVisibilityPlugin, ModularGrid, SearchPlugin, FiltersPlugin, HeaderMenuPlugin, InfoPlugin, ActionStatusPlugin, InfiniteScrollPlugin, RowActionsPlugin, ResetPlugin, SessionStoragePlugin } = modularGridModule;
		const layout = { type: 'stack', children: [
			{ type: 'zone', key: 'toolbar', className: 'messagehub-panel messagehub-panel--main' },
			{ type: 'zone', key: 'filters', className: 'messagehub-panel messagehub-panel--filters' },
			{ type: 'view', key: 'main', className: 'messagehub-main mg-admin-table-view' },
			{ type: 'zone', key: 'footerInfo', className: 'messagehub-panel messagehub-panel--status' }
		] };
		const adapter = new AjaxAdapter({ url: ENDPOINT_URL, method: 'POST', rowsPath: 'data', totalPath: 'total', fetchOptions: { credentials: 'same-origin', cache: 'no-store', signal: lifetime.signal }, mapRequest(request) { const state = grid ? grid.getState() : {}; const sort = request.sortKey ? [{ key: request.sortKey, dir: request.sortDirection || 'asc', type: 'string' }] : []; return { mode: 'page', page: request.page || 1, pageSize: request.pageSize || 50, search: request.search || '', sort, filters: buildFilterPayload(state.filters || {}) }; }, mapResponse(result) {
			if (!result?.ok || !Array.isArray(result.data) || !Number.isInteger(result.total)) throw new Error(I18N.error);
			return { rows: result.data, total: result.total };
		} });
		grid = new ModularGrid(root.querySelector('#messagehub-queue-grid'), {
			layout, adapter, strings: GRID_STRINGS, dataMode: 'server', server: { searchDebounceMs: 220, watchStateKeys: ['query', 'filters'] }, features: { paging: false },
			plugins: [createQueueActionsPlugin(), ...transfer.plugins, ColumnVisibilityPlugin, SearchPlugin, FiltersPlugin, HeaderMenuPlugin, InfoPlugin, ActionStatusPlugin, RowActionsPlugin, ResetPlugin, SessionStoragePlugin, InfiniteScrollPlugin],
			pluginOptions: {
				...transfer.pluginOptions,
				search: { zone: 'toolbar', order: 10, label: tr('search', 'Search'), placeholder: tr('queue_search_placeholder', 'Search id, type, subject or error') },
				filters: { zone: 'filters', order: 10, stateKey: 'filters', showClearButton: true, clearLabel: tr('clear_filters', 'Clear filters'), fields: [
					{ key: 'status', label: tr('status', 'Status'), type: 'select', options: [{ value: '', label: tr('all_statuses', 'All statuses') }, { value: 'queued', label: tr('status_queued', 'Queued') }, { value: 'retry_wait', label: tr('status_retry_wait', 'Retry wait') }, { value: 'processing', label: tr('status_processing', 'Processing') }, { value: 'sent', label: tr('status_sent', 'Sent') }, { value: 'failed', label: tr('status_failed', 'Failed') }, { value: 'cancelled', label: tr('status_cancelled', 'Cancelled') }] },
					{ key: 'transport_name_exact', label: tr('transport', 'Transport'), type: 'select', options: TRANSPORT_FILTER_OPTIONS },
					{ key: 'type_name_exact', label: tr('type', 'Type'), type: 'select', options: TYPE_FILTER_OPTIONS }
				] },
				reset: { zone: 'toolbar', order: 20, label: tr('reset', 'Reset'), sections: ['query', 'filters', 'columns', 'selection'] },
				sessionStorage: { key: 'messagehub-queue-grid', sections: ['query', 'filters', 'columns'] },
				info: { zone: 'footerInfo', order: 10, displayMode: 'loaded' },
				actionStatus: { zone: 'footerInfo', element: status },
				infiniteScroll: { threshold: 180, pageSize: 50, containerSelector: '.mg-table-scroll' },
				rowActions: { headerMenu: { enabled: true, items: [{ type: 'columnVisibility', label: GRID_STRINGS.columns, showReset: true, resetLabel: GRID_STRINGS.resetColumns }] }, items: [
					{ key: 'cancel', label: tr('cancel', 'Cancel'), async onClick(context) { await postJson({ mode: 'cancel', id: context.row.id }); await refreshGrid(); setLog(tr('cancelled_item', 'Cancelled {id}.', { id: context.row.id })); } },
					...transfer.rowActions
				] }
			},
			columns: [
				{ key: 'created_at', label: tr('created', 'Created'), width: 170 },
				{ key: 'status', label: tr('status', 'Status'), width: 120, render: statusPill },
				{ key: 'type_name', label: tr('type', 'Type'), width: 220 },
				{ key: 'subject', label: tr('subject', 'Subject'), width: 360, render: value => modularGridModule.createCellLabel(value, { icon: 'clock' }) },
				{ key: 'transport_name', label: tr('transport', 'Transport'), width: 140 },
				{ key: 'attempts', label: tr('attempts', 'Attempts'), width: 100 },
				{ key: 'last_error', label: tr('last_error', 'Last error'), width: 360 },
				{ key: 'id', label: tr('id', 'ID'), width: 260, visible: false }
			]
		});
		grid.events.on('data:error', () => { if (!lifetime.signal.aborted) status.textContent = I18N.error; });
		await grid.init();
		if (!lifetime.signal.aborted && !grid.getState().data.error) setLog(tr('queue_loaded', 'Queue loaded.'));
	} catch (error) {
		if (!lifetime.signal.aborted) {
			console.error('MessageHub queue grid initialization failed:', error);
			status.textContent = I18N.error;
		}
		destroy();
	}
})();
</script>
