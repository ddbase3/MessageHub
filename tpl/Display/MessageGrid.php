<?php declare(strict_types=1);

$resolve = $this->_['resolve'];
$t = $this->_['translations'];
$id = 'message_grid_' . bin2hex(random_bytes(8));
$e = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$json = static fn($value): string => json_encode($value, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
?>
<link rel="stylesheet" href="<?= $e($resolve('plugin/ClientStack/assets/modulargrid/styles/modulargrid.css')) ?>">
<?php if ($mode !== 'types') { ?>
<link rel="stylesheet" href="<?= $e($resolve('plugin/ClientStack/assets/modulardialog/styles/modulardialog.css')) ?>">
<?php } ?>
<section id="<?= $id ?>">
	<h3><?= $e($t['title']) ?></h3>
	<p><?= $e($t['lead']) ?></p>
	<div data-grid></div>
	<div data-status role="status"></div>
	<span data-meta></span>
</section>
<script>
(async function() {
	const root = document.getElementById(<?= $json($id) ?>);
	if (!root || root.dataset.ready) return;
	root.dataset.ready = '1';
	const labels = <?= $json($t) ?>;
	const strings = <?= $json($this->_['grid_strings']) ?>;
	const lifetime = new AbortController();
	const status = root.querySelector('[data-status]');
	const meta = root.querySelector('[data-meta]');
	const mode = <?= $json($mode) ?>;
	let grid, dialog;
	const destroy = () => {
		if (lifetime.signal.aborted) return;
		lifetime.abort();
		observer.disconnect();
		window.removeEventListener('pagehide', destroy);
		grid?.destroy();
		dialog?.destroy();
	};
	const observer = new MutationObserver(() => { if (!root.isConnected) destroy(); });
	observer.observe(document.body, { childList: true, subtree: true });
	window.addEventListener('pagehide', destroy, { once: true });
	try {
		const mg = await import(new URL(<?= $json($resolve('plugin/ClientStack/assets/modulargrid/index.js')) ?>, document.baseURI).href);
		if (lifetime.signal.aborted || !root.isConnected) { destroy(); return; }
		const inbox = mode === 'inbox';
		const personal = mode === 'preferences';
		const publishUnread = count => {
			if (inbox && !lifetime.signal.aborted && root.isConnected) {
				document.dispatchEvent(new CustomEvent('base3:messenger-unread', { detail: count }));
			}
		};
		const endpoint = <?= $json($this->_['service']) ?>;
		const csrf = <?= $json($this->_['csrf'] ?? '') ?>;
		const channel = name => labels['transport_label_' + name] || name;
		const node = (tag, text) => {
			const result = document.createElement(tag);
			if (text !== undefined) result.textContent = text;
			return result;
		};
		let pending = false;
		if (personal || inbox) {
			const md = await import(new URL(<?= $json($resolve('plugin/ClientStack/assets/modulardialog/index.js')) ?>, document.baseURI).href);
			if (lifetime.signal.aborted || !root.isConnected) { destroy(); return; }
			dialog = md.createStandardDialog({
				id: root.id + '_dialog', strings: <?= $json($this->_['dialog_strings'] ?? []) ?>,
				size: 'large', title: labels.title, content: node('div'),
				closeButtonPlugin: { label: labels.close }, statusPlugin: { renderEmpty: false }, buttons: []
			});
			dialog.init();
		}
		function show(title, content, buttons = []) {
			dialog.execute('setTitle', title);
			dialog.execute('setContent', content);
			dialog.execute('setButtons', buttons);
			dialog.open();
		}
		async function change(mode, id, fields = {}) {
			if (pending || lifetime.signal.aborted) return;
			pending = true;
			try {
				const response = await fetch(endpoint, { method: 'POST', credentials: 'same-origin', cache: 'no-store',
					signal: lifetime.signal, headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
					body: JSON.stringify({ csrf, mode, id, ...fields }) });
				if (response.status === 401 || response.status === 403) {
					publishUnread(null);
					destroy();
					root.replaceChildren(status);
					status.textContent = labels.error;
					return;
				}
				if (!response.ok) throw new Error();
				const data = await response.json();
				if (!data.ok || lifetime.signal.aborted) throw new Error();
				if (mode === 'open') {
					const body = node('div');
					body.style.whiteSpace = 'pre-wrap';
					body.style.overflowWrap = 'anywhere';
					for (const part of data.message.body_text.split(/(https:\/\/[^\s<>"']+)/g)) {
						if (!/^https:\/\/[^\s<>"']+$/.test(part)) { body.append(part); continue; }
						const link = node('a', part);
						link.href = part;
						link.rel = 'noopener noreferrer';
						body.append(link);
					}
					show(data.message.subject, body);
				} else {
					dialog.close();
				}
				await grid.reload({ page: 1 });
			} catch (error) {
				if (!lifetime.signal.aborted) status.textContent = labels.error;
			} finally { pending = false; }
		}
		function edit(row) {
			const panel = node('fieldset');
			panel.append(node('legend', labels.channels));
			function box(text, checked) {
				const label = node('label');
				label.style.display = 'block';
				const input = node('input');
				input.type = 'checkbox';
				input.checked = checked;
				label.append(input, ' ', text);
				panel.append(label);
				return input;
			}
			const standard = box(labels.use_default, !row.custom);
			if (!row.channels.length) panel.append(node('p', labels.no_channels));
			else if (!row.defaults.length) panel.append(node('p', labels.no_default));
			const mail = row.mail || [];
			const boxes = row.channels.map(name => {
				const input = box(channel(name), row.selected.includes(name));
				input.value = name;
				return input;
			});
			const none = box(labels.opt_out, row.custom && !row.selected.length);
			const values = () => boxes.filter(input => input.checked).map(input => input.value);
			for (const input of boxes) input.onchange = () => {
				standard.checked = false;
				if (input.checked && mail.includes(input.value)) {
					for (const other of boxes) {
						if (other !== input && mail.includes(other.value)) other.checked = false;
					}
				}
				none.checked = !values().length;
			};
			none.onchange = () => {
				standard.checked = false;
				boxes.forEach(input => input.checked = false);
				none.checked = true;
			};
			standard.onchange = () => {
				if (standard.checked) boxes.forEach(input => input.checked = row.defaults.includes(input.value));
				none.checked = !standard.checked && !values().length;
			};
			show(row.label, panel, [{ key: 'save', label: labels.save, action: () => {
				if (row.custom && row.selected.some(name => !row.channels.includes(name)) &&
					!standard.checked && !none.checked && boxes.every(input => input.checked === row.selected.includes(input.value))) {
					dialog.close();
					return;
				}
				return standard.checked ? change('reset', row.id) : change('save', row.id, { channels: values() });
			} }]);
		}
		const rowActions = inbox ? [
			{ key: 'open', label: labels.show_detail, onClick: ({row}) => change('open', row.id) },
			...['read', 'unread', 'archive', 'restore'].map(key => ({
				key, icon: { read: 'check-lg', unread: 'eye-slash', archive: 'folder', restore: 'arrow-counterclockwise' }[key],
				label: labels[key], onClick: ({row}) => change(key, row.id),
				isVisible: ({row}) => ({ read: !row.read_at, unread: !!row.read_at, archive: !Number(row.archived), restore: !!Number(row.archived) })[key]
			})),
			{ key: 'delete', label: labels.delete, onClick: ({row}) => show(labels.delete, node('p', row.subject),
				[{ key: 'delete', label: labels.delete, danger: true, action: () => change('delete', row.id) }]) }
		] : personal ? [{ key: 'edit', label: labels.edit, onClick: ({row}) => edit(row) }] : [];
		const formats = <?= $json($this->_['formats']) ?>;
		const exportKeys = <?= $json($this->_['export_fields']) ?>;
		const fieldNames = { type_name: labels.type, received_at: labels.created, read_at: labels.read,
			defaults: labels.default, selected: strings.selected, languages: labels.language, placeholders: labels.parameters };
		async function transfer({exporter, scope, fields, selectedRowIds}, copy = false, single = false) {
			try {
				const {query, filters} = grid.getState();
				const response = await fetch(endpoint, {method: 'POST', credentials: 'same-origin', cache: 'no-store',
					signal: lifetime.signal, headers: {'Content-Type':'application/json','X-Requested-With':'XMLHttpRequest'},
					body: JSON.stringify({mode:'export', csrf, format:exporter, scope, fields, ids:selectedRowIds,
						search:query.search, sort:[{key:query.sortKey, dir:query.sortDirection}], filters})});
				if (!response.ok) throw new Error();
				const data = await response.json();
				if (!data.ok || lifetime.signal.aborted) throw new Error();
				if (copy) {
					const rows = JSON.parse(data.content).rows;
					await navigator.clipboard.writeText(JSON.stringify(single ? rows[0] : rows, null, 2));
					status.textContent = labels.copied;
				} else {
					const url = URL.createObjectURL(new Blob([data.content], {type:exporter === 'json' ? 'application/json' : 'text/csv'}));
					const link = node('a');
					link.href = url;
					link.download = mode + '.' + exporter;
					link.click();
					setTimeout(() => URL.revokeObjectURL(url), 1000);
				}
				return true;
			} catch (error) {
				status.textContent = copy ? labels.copy_error : labels.export_error;
				if (copy) return false;
				throw new Error(labels.export_error);
			}
		}
		const copyRecords = (ids, single = false) => transfer({
			exporter:'json', scope:'selected', fields:exportKeys, selectedRowIds:ids
		}, true, single);
		if (formats.includes('json')) rowActions.push({key:'copy-clipboard', group:'export', icon:'copy',
			label:labels.copy_record, onClick:({row}) => copyRecords([row.id], true)});
		const fields = inbox ? [
			{ key: 'folder', label: labels.status, type: 'select', options: [
				{ value: '', label: labels.inbox }, { value: 'unread', label: labels.unread }, { value: 'archive', label: labels.archived }] },
			{ key: 'type_name', label: labels.type, type: 'text' },
			{ key: 'received_at', label: labels.created, type: 'text' }
		] : personal ? [{key: 'name', label: labels.type, type: 'text'}] : [{ key: 'languages', label: labels.language, type: 'text' }];
		const actions = {
			name: 'messageTypeActions',
			layoutContributions: [{ zone: 'toolbar', order: 5, render() {
				const wrapper = document.createElement('div');
				wrapper.className = 'mg-inline-buttons';
				const reload = document.createElement('button');
				reload.type = 'button';
				reload.className = 'mg-button';
				reload.textContent = labels.refresh_list;
				reload.addEventListener('click', () => grid.reload({ page: 1 }));
				wrapper.append(mg.addControlIcon(reload, 'arrow-clockwise'));
				if (inbox) {
					const read = node('button', labels.read_all);
					read.type = 'button';
					read.className = 'mg-button';
					read.onclick = () => change('read_all', '');
					wrapper.append(mg.addControlIcon(read, 'check-lg'));
				}
				return wrapper;
			} }, { zone: 'footerInfo', order: 30, render: () => meta }]
		};
		const adapter = new mg.AjaxAdapter({
			url: <?= $json($this->_['service']) ?>, method: 'GET',
			headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
			fetchOptions: { credentials: 'same-origin', cache: 'no-store', signal: lifetime.signal },
			mapRequest(request) {
				return { page: request.page, pageSize: request.pageSize, search: request.search,
					sort: request.sortKey, direction: request.sortDirection,
					...Object.fromEntries(fields.map(field => ['filters[' + field.key + ']', grid.getState().filters?.[field.key]])) };
			},
			mapResponse(result) {
				if (!result?.ok || !Array.isArray(result.data) || !Number.isInteger(result.total)) throw new Error(labels.error);
				return { rows: result.data, total: result.total };
			}
		});
		grid = new mg.ModularGrid(root.querySelector('[data-grid]'), {
			strings, adapter, dataMode: 'server', server: { searchDebounceMs: 220, watchStateKeys: ['query', 'filters'] },
			layout: { type: 'stack', children: [{ type: 'zone', key: 'toolbar' }, { type: 'zone', key: 'filters' },
				{ type: 'view', key: 'main', className: 'mg-admin-table-view' }, { type: 'zone', key: 'footerInfo' }] },
			features: { paging: false }, pageSize: 50, sort: inbox ? { key: 'received_at', direction: 'desc' } : { key: 'name', direction: 'asc' },
			plugins: [actions, ...(formats.length ? [mg.SelectionPlugin, mg.BulkActionsPlugin, mg.ExportPlugin] : []), mg.SearchPlugin, mg.FiltersPlugin, mg.HeaderMenuPlugin, mg.InfoPlugin, mg.ActionStatusPlugin,
				mg.ColumnVisibilityPlugin, mg.ResetPlugin, mg.RowActionsPlugin, mg.InfiniteScrollPlugin],
			pluginOptions: {
				selection: {rowIdKey:'id', showSummary:false, selectPageLabel:labels.select_loaded,
					rowLabel:row => strings.selected + ': ' + row.id},
				bulkActions: {zone:'toolbar', order:30, rowIdKey:'id', items:[
					{key:'copy-selected-clipboard', label:labels.copy_selection, successLabel:labels.copied,
						icon:'copy', visible:formats.includes('json'), requiresLoadedRows:false, onClick:ctx => copyRecords(ctx.selectedRowIds)},
					{key:'clear-selection', label:labels.clear_selection, icon:'x-circle-fill', command:'clearSelection'}
				]},
				export: {zone:'toolbar', order:100, exporters:formats.map(name => ({name,label:name.toUpperCase()})),
					defaultExporter:'json', defaultScope:'selected', scopes:[{key:'selected',label:strings.selected},
						{key:'filtered',label:labels.filtered},{key:'all',label:labels.all}],
					fields:exportKeys.map(key => ({key,label:fieldNames[key] || labels[key]})), defaultFields:exportKeys,
					labels:{formatTab:labels.format_tab,dataTab:labels.data_tab,fieldsTab:labels.fields_tab,
						working:strings.loading,failed:labels.export_error,noFields:labels.choose_fields},
					onExport:options => transfer(options)},
				search: { zone: 'toolbar', order: 10, label: labels.search, placeholder: strings.searchPlaceholder },
				reset: { zone: 'toolbar', order: 20, label: labels.reset, sections: ['query', 'filters', 'columns', 'selection'] },
				filters: { zone: 'filters', order: 10, stateKey: 'filters', showClearButton: true, clearLabel: strings.clearFilters,
					fields },
				info: { zone: 'footerInfo', order: 10, displayMode: 'loaded' },
				actionStatus: { zone: 'footerInfo', order: 20, element: status },
				rowActions: { headerMenu: { enabled: true, items: [{ type: 'columnVisibility', label: strings.columns,
					showReset: true, resetLabel: strings.resetColumns }] }, items: rowActions },
				infiniteScroll: { threshold: 180, pageSize: 50, containerSelector: '.mg-table-scroll' }
			},
			columns: inbox ? [
				{ key: 'subject', label: labels.subject, width: 350, render: value => mg.createCellLabel(value, { icon: 'file-earmark-text' }) },
				{ key: 'type_name', label: labels.type, width: 220 },
				{ key: 'received_at', label: labels.created, width: 195 },
				{ key: 'read_at', label: labels.status, width: 145, render: value => mg.createStatusPill(value ? labels.read : labels.unread, value ? 'disabled' : 'enabled') }
			] : personal ? [
				{ key: 'label', label: labels.type, width: 290, render: value => mg.createCellLabel(value, { icon: 'gear' }) },
				{ key: 'channels', label: labels.available_channels, width: 250, render: value => mg.createCellPills(
					value.length ? value.map(channel) : [labels.no_channels]) },
				{ key: 'selected', label: labels.channels, width: 300, render: (value, row) => mg.createCellPills(
					row.custom && !value.length ? [labels.opt_out] :
						!row.channels.length ? [labels.no_channels] :
						!value.length ? [labels.no_default] :
						value.map(name => row.channels.includes(name) ? channel(name) : labels.unavailable)) },
				{ key: 'custom', label: labels.status, width: 180, render: value => value ? labels.custom : labels.use_default }
			] : [
				{ key: 'name', label: labels.name, width: 250, render: value => mg.createCellLabel(value, { icon: 'gear' }) },
				{ key: 'label', label: labels.label, width: 210 },
				{ key: 'description', label: labels.description, width: 300 },
				{ key: 'languages', label: labels.language, width: 130, render: value => mg.createCellPills(value.split(', ')) },
				{ key: 'parameters', label: labels.parameters, width: 310 }
			]
		});
		grid.events.on('data:loaded', event => {
			if (inbox) publishUnread(event.result.payload.unread);
			meta.textContent = inbox ? labels.unread + ' (' + event.result.payload.unread + ')' : new Date().toLocaleString();
		});
		grid.events.on('data:error', event => {
			if (lifetime.signal.aborted) return;
			if ([401, 403].includes(event.status)) { publishUnread(null); destroy(); root.replaceChildren(status); }
			status.textContent = labels.error;
		});
		await grid.init();
	} catch (error) {
		if (!lifetime.signal.aborted) status.textContent = labels.error;
		destroy();
	}
})();
</script>
