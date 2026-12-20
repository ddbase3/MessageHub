/**
 * Shared server-authorized MessageHub grid transfer configuration.
 * Selection remains owned by ModularGrid; the endpoint resolves stable IDs.
 */
export function createMessageGridTransfer({ mg, endpoint, getState, signal, status, filename,
	formats, exportKeys, fieldNames, labels, strings, csrf = '', rowIdKey = 'id' }) {
	async function transfer({exporter, scope, fields, selectedRowIds}, copy = false, single = false) {
		try {
			const {query, filters} = getState();
			const response = await fetch(endpoint, {method: 'POST', credentials: 'same-origin', cache: 'no-store',
				signal, headers: {'Content-Type':'application/json','X-Requested-With':'XMLHttpRequest'},
				body: JSON.stringify({mode:'export', csrf, format:exporter, scope, fields, ids:selectedRowIds,
					search:query.search, sort:[{key:query.sortKey, dir:query.sortDirection}], filters})});
			if (!response.ok) throw new Error();
			const data = await response.json();
			if (!data.ok || signal.aborted) throw new Error();
			if (copy) {
				const rows = JSON.parse(data.content).rows;
				await navigator.clipboard.writeText(JSON.stringify(single ? rows[0] : rows, null, 2));
				status.textContent = labels.copied;
			} else {
				const url = URL.createObjectURL(new Blob([data.content], {type:exporter === 'json' ? 'application/json' : 'text/csv'}));
				const link = document.createElement('a');
				link.href = url;
				link.download = filename + '.' + exporter;
				link.click();
				setTimeout(() => URL.revokeObjectURL(url), 1000);
			}
			return true;
		} catch (error) {
			if (!signal.aborted) status.textContent = copy ? labels.copy_error : labels.export_error;
			if (copy) return false;
			throw new Error(labels.export_error);
		}
	}
	const copyRecords = (ids, single = false) => transfer({
		exporter:'json', scope:'selected', fields:exportKeys, selectedRowIds:ids
	}, true, single);
	return {
		plugins: formats.length ? [mg.SelectionPlugin, mg.BulkActionsPlugin, mg.ExportPlugin] : [],
		rowActions: formats.includes('json') ? [{
			key: 'copy-clipboard', group: 'export', icon: 'copy', label: labels.copy_record,
			onClick: ({row}) => copyRecords([row[rowIdKey]], true)
		}] : [],
		pluginOptions: {
			selection: {rowIdKey, showSummary:false, selectPageLabel:labels.select_loaded,
				rowLabel:row => strings.selected + ': ' + row[rowIdKey]},
			bulkActions: {zone:'toolbar', order:30, rowIdKey, items:[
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
				onExport:options => transfer(options)}
		}
	};
}
