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
$modularDialogCssUrl = (string) $resolve('plugin/ClientStack/assets/modulardialog/styles/modulardialog.css');
$modularDialogJsUrl = (string) $resolve('plugin/ClientStack/assets/modulardialog/index.js');
$serviceUrl = (string) $this->_['service'];
$transferUrl = (string)$resolve('plugin/MessageHub/assets/message-grid-transfer.js');
$rootId = 'messagehub_templates_' . bin2hex(random_bytes(8));
$json = static fn($value): string => json_encode(
	$value,
	JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_THROW_ON_ERROR
);
$transportOptions = is_array($this->_['transport_options'] ?? null) ? $this->_['transport_options'] : [];
$translations = is_array($this->_['translations'] ?? null) ? $this->_['translations'] : [];
$gridStrings = is_array($this->_['grid_strings'] ?? null) ? $this->_['grid_strings'] : [];
$dialogStrings = is_array($this->_['dialog_strings'] ?? null) ? $this->_['dialog_strings'] : [];
$e = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$t = static fn(string $key, string $fallback): string => trim((string)($translations[$key] ?? '')) !== ''
	? (string)$translations[$key]
	: $fallback;
?>
<link rel="stylesheet" href="<?php echo htmlspecialchars($modularGridCssUrl, ENT_QUOTES); ?>" />
<link rel="stylesheet" href="<?php echo htmlspecialchars($modularDialogCssUrl, ENT_QUOTES); ?>" />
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





	.messagehub-dialog-surface { width: min(920px, 100%); max-height: min(780px, 100%); }
	.messagehub-dialog-surface .md-shell-body { display: grid; gap: 12px; }
	.messagehub-editor { display: grid; gap: 12px; min-width: 0; }
	.messagehub-form-row { display: grid; gap: 5px; }
	.messagehub-form-row-inline { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
	.messagehub-form-label { color: #555; font-size: 12px; font-weight: 600; line-height: 1.3; }
	.messagehub-form-input, .messagehub-form-select, .messagehub-form-textarea { width: 100%; border: 1px solid #cfcfcf; border-radius: 4px; background: #fff; color: #222; font: inherit; font-size: 13px; line-height: 1.4; padding: 7px 9px; }
	.messagehub-form-input[readonly] { background: #f5f5f5; color: #666; cursor: not-allowed; }
	.messagehub-form-textarea { min-height: 180px; resize: vertical; }
	.messagehub-form-textarea-monospace { min-height: 260px; font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", "Courier New", monospace; font-size: 12px; white-space: pre; }
	.messagehub-form-hint { color: #666; font-size: 12px; line-height: 1.35; }
	.messagehub-error { display: none; padding: 8px 10px; border: 1px solid #e4b9b9; border-radius: 6px; background: #fff0f0; color: #8a1f1f; font-size: 13px; line-height: 1.4; }
	.messagehub-error.is-visible { display: block; }
	@media (max-width: 720px) { .messagehub-form-row-inline { grid-template-columns: 1fr; } }
	.messagehub-enabled-field { display: flex; gap: 7px; align-items: center; align-self: center; justify-self: start; cursor: pointer; }
	.messagehub-enabled-field input[type=checkbox] { margin: 0; width: auto; min-height: 0; }
	.messagehub-delivery-row > fieldset { margin: 0; min-width: 0; border: 1px solid #cfcfcf; border-radius: 4px; padding: 8px 12px; }
	.messagehub-delivery-row > label { grid-template-rows: auto 1fr; min-width: 0; }
	.messagehub-delivery-row textarea { box-sizing: border-box; height: 100%; }
	.messagehub-delivery-row fieldset label { display: flex; align-items: center; gap: 5px; overflow-wrap: anywhere; }
	.messagehub-delivery-row .messagehub-channel {
		display: grid;
		grid-template-columns: minmax(0, 1fr) repeat(2, minmax(70px, 25%));
		align-items: center;
		gap: 5px;
		padding-block: 5px;
		border-bottom: 1px solid #ddd;
		overflow-wrap: anywhere;
		font-size: 13px;
	}
	.messagehub-channel > :is(label, strong) { justify-content: center; text-align: center; cursor: pointer; }
	.messagehub-channel input[type=checkbox] { margin: 0; width: 18px; height: 18px; cursor: pointer; }
	.messagehub-channel small { display: block; color: #804000; }
	.messagehub-channel label { min-height: 28px; }
</style>

<div class="messagehub-shell" id="<?= $e($rootId) ?>">
	<h1><?php echo $e($t('title', 'Message templates')); ?></h1>
	<p><?php echo $e(
		$t(
			'lead',
			'Message templates define stable message types, labels, descriptions and optional default transports.'
		)
	); ?></p>
	<div class="messagehub-grid">
		<div id="messagehub-template-grid"></div>
		<div id="messagehub-template-output" class="messagehub-output mg-action-status" role="status"></div>
	</div>
</div>

<template id="messagehub-template-editor-template">
	<div id="messagehub-template-editor" class="messagehub-editor">
		<div id="messagehub-template-error" class="messagehub-error"></div>
		<input type="hidden" id="messagehub-template-id" />
		<div class="messagehub-form-row-inline">
			<label class="messagehub-form-row">
				<span class="messagehub-form-label"><?php echo $e(
					$t(
						'message_type_id',
						'Message type ID'
					)
				); ?></span>
				<input type="text" id="messagehub-template-type-name" class="messagehub-form-input" autocomplete="off" />
				<span class="messagehub-form-hint"><?php echo $e(
					$t(
						'message_type_hint',
						'Stable provider identifier. It cannot be changed after the template is created.'
					)
				); ?></span>
			</label>
			<label class="messagehub-form-row">
				<span class="messagehub-form-label"><?php echo $e($t('label', 'Label')); ?></span>
				<input type="text" id="messagehub-template-label" class="messagehub-form-input" autocomplete="off" />
				<span class="messagehub-form-hint">&nbsp;</span>
			</label>
		</div>
		<div class="messagehub-form-row-inline">
			<label class="messagehub-form-row">
				<span class="messagehub-form-label"><?php echo $e(
					$t(
						'default_transport',
						'Default transport'
					)
				); ?></span>
				<select id="messagehub-template-default-transport" class="messagehub-form-select">
					<option value=""><?php echo $e(
						$t(
							'use_system_default',
							'Use system default'
						)
					); ?></option>
					<?php foreach($transportOptions as $transportOption) { ?>
						<option value="<?php echo htmlspecialchars(
							(string)($transportOption['value'] ?? ''),
							ENT_QUOTES
						); ?>"><?php echo htmlspecialchars(
							(string)($transportOption['label'] ?? $transportOption['value'] ?? ''),
							ENT_QUOTES
						); ?></option>
					<?php } ?>
				</select>
				<span class="messagehub-form-hint"><?php echo $e(
					$t(
						'default_transport_hint',
						'Leave empty to use the system-wide default transport.'
					)
				); ?></span>
			</label>
			<label class="messagehub-enabled-field">
				<input type="checkbox" id="messagehub-template-enabled" />
				<?= $e($translations['enabled']) ?>
			</label>
		</div>
		<div class="messagehub-form-row-inline messagehub-delivery-row">
			<fieldset>
				<legend><?= $e($translations['channels']) ?></legend>
				<p class="messagehub-form-hint"><?= $e($translations['channel_inheritance']) ?> <?= $e($translations['channel_guide']) ?></p>
				<div class="messagehub-channel">
					<span><?= $e($translations['transport']) ?></span>
					<strong><?= $e($translations['allow_channel']) ?></strong>
					<strong><?= $e($translations['default']) ?></strong>
				</div>
				<?php foreach ($transportOptions as $option) { if (empty($option['personal'])) continue; ?>
					<div class="messagehub-channel">
						<span><?= $e($option['label']) ?>
							<?php if (empty($option['active'])) { ?><small><?= $e($translations['disabled']) ?></small><?php } ?>
						</span>
						<label><input type="checkbox" data-allow data-kind="<?= $e($option['personal']) ?>" value="<?= $e($option['value']) ?>"
							aria-label="<?= $e($translations['allow_channel'] . ' ' . $option['label']) ?>"></label>
						<label><input type="checkbox" data-default value="<?= $e($option['value']) ?>"
							aria-label="<?= $e($translations['default'] . ' ' . $option['label']) ?>"></label>
					</div>
				<?php } ?>
				<p class="messagehub-form-hint"><?= $e($translations['activation_hint']) ?></p>
			</fieldset>
			<label class="messagehub-form-row">
				<span class="messagehub-form-label"><?php echo $e(
					$t(
						'description',
						'Description'
					)
				); ?></span>
				<textarea id="messagehub-template-description" class="messagehub-form-textarea" spellcheck="false"></textarea>
			</label>
		</div>
		<span class="messagehub-form-hint"><?php echo $e(
			$t(
				'description_hint',
				'The technical template ID is generated internally. Scope remains global in the current MessageHub runtime.'
			)
		); ?></span>
	</div>
</template>

<script type="module">
(async function() {
	const root = document.getElementById(<?= $json($rootId) ?>);
	if (!root || root.dataset.ready) return;
	root.dataset.ready = "1";
	const ENDPOINT_URL = <?php echo json_encode($serviceUrl, JSON_UNESCAPED_SLASHES); ?>;
	const MODULAR_GRID_URL = <?php echo json_encode($modularGridJsUrl, JSON_UNESCAPED_SLASHES); ?>;
	const MODULAR_DIALOG_URL = <?php echo json_encode($modularDialogJsUrl, JSON_UNESCAPED_SLASHES); ?>;
	const I18N = <?php echo json_encode($translations, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
	const GRID_STRINGS = <?php echo json_encode($gridStrings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
	const DIALOG_STRINGS = <?php echo json_encode(
		$dialogStrings,
		JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
	); ?>;
	const TRANSPORT_FILTER_OPTIONS = [{ value: '', label: tr('all_transports', 'All transports') }, ...<?php echo json_encode(
		$transportOptions,
		JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
	); ?>];
	const BATCH_SIZE = 50;
	const formats = <?= $json($this->_['formats']) ?>;
	const exportKeys = <?= $json($this->_['export_fields']) ?>;
	const lifetime = new AbortController();
	const status = root.querySelector('#messagehub-template-output');
	const destroy = () => {
		if (lifetime.signal.aborted) return;
		lifetime.abort();
		observer.disconnect();
		window.removeEventListener('pagehide', destroy);
		grid?.destroy();
		editorDialog?.destroy();
	};
	const observer = new MutationObserver(() => { if (!root.isConnected) destroy(); });
	observer.observe(document.body, { childList: true, subtree: true });
	window.addEventListener('pagehide', destroy, { once: true });
	let grid = null;
	let editorDialog = null;
	let editorContent = null;
	let currentEditorRecord = null;

	function tr(key, fallback, replacements = {}) { let text = String(I18N[key] || fallback || key); Object.entries(replacements).forEach(([name, value]) => { text = text.split('{' + name + '}').join(String(value)); }); return text; }

	function getText(value, placeholder = '-') {
		if(value === null || value === undefined || value === '') { return placeholder; }
		return String(value);
	}

	function apiError(response, fallback) {
		const error = getText(response && response.error, '');
		if(error === 'Message template not found.') { return tr('error_template_not_found', 'Message template not found.'); }
		if(error === 'Message type ID is required.') { return tr('error_type_required', 'Message type ID is required.'); }
		if(error.indexOf('Unknown default transport: ') === 0) { return tr('error_unknown_default_transport', 'Unknown default transport: {transport}', { transport: error.substring('Unknown default transport: '.length) }); }
		return error !== '' ? error : fallback;
	}

	function log(message) {
		const output = status;
		if(!output) { return; }
		output.replaceChildren();
		const label = document.createElement('strong');
		label.textContent = tr('last_action', 'Last action:');
		output.appendChild(label);
		output.appendChild(document.createTextNode(' ' + getText(message, tr('none_label', 'None'))));
	}

	function createButton(className, text) {
		const button = document.createElement('button');
		button.type = 'button';
		button.className = className;
		button.textContent = text;
		return button;
	}

	function buildFilterPayload(filters) {
		const result = {};
		Object.entries(filters || {}).forEach(([key, value]) => {
			if(value === '' || value === null || value === undefined) { return; }
			result[key] = value;
		});
		return result;
	}

	function rowEnabledValue(row) {
		if(row && (row.enabled === 0 || row.enabled === '0' || row.enabled === false)) { return '0'; }
		if(row && typeof row.enabled_label === 'string' && row.enabled_label.toLowerCase() === 'disabled') { return '0'; }
		return '1';
	}

	async function postJson(payload) {
		const response = await fetch(ENDPOINT_URL, { method: 'POST', credentials: 'same-origin', cache: 'no-store', signal: lifetime.signal, headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) });
		if(!response.ok) { throw new Error(tr('request_failed_status', 'Request failed with status {status}', { status: response.status })); }
		return response.json();
	}

	
	async function refreshGrid() {
		if (grid && !lifetime.signal.aborted) await grid.reload({ page: 1 });
	}

	function createEditorContent() {
		if(editorContent) { return editorContent; }
		const template = document.querySelector('#messagehub-template-editor-template');
		if(!template || !template.content) { throw new Error(tr('editor_template_not_found', 'Message template editor template not found.')); }
		const fragment = template.content.cloneNode(true);
		const content = fragment.querySelector('#messagehub-template-editor');
		if(!content) { throw new Error(tr('editor_content_not_found', 'Message template editor content not found.')); }
		editorContent = content;
		return editorContent;
	}

	function getEditorElements() {
		const root = editorContent;
		return {
			root,
			error: root ? root.querySelector('#messagehub-template-error') : null,
			id: root ? root.querySelector('#messagehub-template-id') : null,
			typeName: root ? root.querySelector('#messagehub-template-type-name') : null,
			label: root ? root.querySelector('#messagehub-template-label') : null,
			description: root ? root.querySelector('#messagehub-template-description') : null,
			defaultTransport: root ? root.querySelector('#messagehub-template-default-transport') : null,
			enabled: root ? root.querySelector('#messagehub-template-enabled') : null
		};
	}

	function clearEditorError() {
		const elements = getEditorElements();
		if(elements.error) { elements.error.textContent = ''; elements.error.classList.remove('is-visible'); }
		if(editorDialog && typeof editorDialog.execute === 'function') { editorDialog.execute('clearStatus'); }
	}

	function setEditorError(message) {
		const elements = getEditorElements();
		const text = getText(message, '');
		if(elements.error) { elements.error.textContent = text; elements.error.classList.toggle('is-visible', text !== ''); }
		if(text !== '' && editorDialog && typeof editorDialog.execute === 'function') { editorDialog.execute('setStatus', { message: text, type: 'error' }); }
	}

	function buildEditorButtons(isExisting) {
		return [
			{ key: 'restoreDefaults', label: I18N.reset, hidden: !isExisting || !currentEditorRecord?.fixed,
				action() {
					const defaults = currentEditorRecord.defaults;
					const elements = getEditorElements();
					elements.defaultTransport.value = defaults.default_transport;
					for (const box of elements.root.querySelectorAll('[data-allow]')) {
						box.checked = defaults.allowed_transports?.includes(box.value) || false;
						box.closest('div').querySelector('[data-default]').checked = defaults.default_transports?.includes(box.value) || false;
					}
					elements.enabled.checked = !!defaults.enabled;
				} },
			{ key: 'delete', label: tr('delete', 'Delete'), danger: true, hidden: !isExisting || currentEditorRecord?.fixed === true, async action() { await deleteCurrentEditorRecord(); } },
			{ key: 'cancel', label: tr('cancel', 'Cancel'), action: 'close' },
			{ key: 'save', label: tr('save', 'Save'), primary: true, busyLabel: tr('saving', 'Saving...'), async action() { await saveEditor(); } }
		];
	}

	function initEditorDialog(modularDialogModule) {
		if(editorDialog) { return editorDialog; }
		if(!modularDialogModule || typeof modularDialogModule.createStandardDialog !== 'function') { throw new Error(tr('dialog_unavailable', 'ModularDialog createStandardDialog export not found.')); }
		const content = createEditorContent();
		editorDialog = modularDialogModule.createStandardDialog({
			id: 'messagehub-template-editor-dialog',
			className: 'messagehub-dialog',
			surfaceClassName: 'messagehub-dialog-surface',
			size: 'large',
			title: tr('dialog_title', 'Message template'),
			content,
			status: '',
			closeButtonPlugin: { label: tr('close', 'Close') },
			strings: DIALOG_STRINGS,
			statusPlugin: { renderEmpty: false },
			buttons: buildEditorButtons(false)
		});
		editorDialog.on('afterClose', () => { currentEditorRecord = null; clearEditorError(); });
		editorDialog.init();
		return editorDialog;
	}

	function openEditor(record = null) {
		const elements = getEditorElements();
		if(!editorDialog || !elements.root) { log(tr('editor_unavailable', 'Message template editor is not available.')); return false; }
		const isExisting = !!record;
		currentEditorRecord = record;
		clearEditorError();
		editorDialog.execute('setTitle', isExisting ? tr('edit_message_template', 'Edit message template') : tr('add_message_template', 'Add message template'));
		editorDialog.execute('setButtons', buildEditorButtons(isExisting));
		elements.id.value = isExisting ? getText(record.id, '') : '';
		elements.typeName.value = isExisting ? getText(record.type_name, '') : '';
		for (const box of elements.root.querySelectorAll('[data-allow]')) {
			const standard = box.closest('div').querySelector('[data-default]');
			box.checked = record?.allowed_transports?.includes(box.value) || false;
			standard.checked = record?.default_transports?.includes(box.value) || false;
			const allow = () => {
				clearEditorError();
				if (box.checked && box.dataset.kind === 'email') {
					for (const other of elements.root.querySelectorAll('[data-allow][data-kind="email"]:checked')) {
						if (other === box) continue;
						other.checked = false;
						other.closest('div').querySelector('[data-default]').checked = false;
					}
				}
				if (!box.checked) standard.checked = false;
				if (box.checked && !elements.root.querySelector('[data-default]:checked')) standard.checked = true;
			};
			box.onchange = allow;
			standard.onchange = () => {
				clearEditorError();
				if (standard.checked) {
					box.checked = true;
					allow();
				}
			};
		}
		elements.typeName.readOnly = isExisting;
		elements.label.readOnly = record?.fixed === true;
		elements.description.readOnly = record?.fixed === true;
		elements.label.value = isExisting ? getText(record.label, '') : '';
		elements.description.value = isExisting ? getText(record.description, '') : '';
		elements.defaultTransport.value = isExisting ? getText(record.default_transport, '') : '';
		elements.enabled.checked = !isExisting || rowEnabledValue(record) === '1';
		editorDialog.open({ source: 'messageTemplateEditor', record });
		window.setTimeout(() => { (isExisting ? elements.label : elements.typeName).focus(); }, 0);
		return true;
	}

	function closeEditor() { if(editorDialog) { editorDialog.close({ source: 'messageTemplateEditor' }); } }

	async function saveEditor() {
		const elements = getEditorElements();
		setEditorError('');
		const payload = {
			mode: 'save',
			id: elements.id.value,
			type_name: elements.typeName.value,
			label: elements.label.value || elements.typeName.value,
			description: elements.description.value,
			allowed_transports: [...elements.root.querySelectorAll('[data-allow]:checked')].map(box => box.value),
			default_transports: [...elements.root.querySelectorAll('[data-default]:checked')].map(box => box.value),
			default_transport: elements.defaultTransport.value,
			enabled: elements.enabled.checked ? '1' : '0'
		};
		if ((payload.allowed_transports.length && !payload.default_transports.length)
			|| elements.root.querySelectorAll('[data-allow][data-kind="email"]:checked').length > 1) {
			setEditorError(I18N.channel_policy);
			return;
		}
		try {
			const response = await postJson(payload);
			if(!response || response.ok !== true) { throw new Error(apiError(response, tr('save_failed', 'Save failed.'))); }
			closeEditor();
			await refreshGrid();
			log(tr('saved_message_template', 'Saved message template {type}.', { type: getText(payload.type_name) }));
		}
		catch(error) { setEditorError(getText(error && error.message, String(error))); }
	}

	async function deleteRecord(row) {
		if(!row || !row.id) { log(tr('missing_message_template_id', 'Missing message template id.')); return; }
		if(!window.confirm(tr('delete_template_confirm', 'Delete template {type}?', { type: getText(row.type_name) }))) { return; }
		try { await postJson({ mode: 'delete', id: row.id }); await refreshGrid(); log(tr('deleted_message_template', 'Deleted message template {type}.', { type: getText(row.type_name) })); }
		catch(error) { log(tr('delete_message_template_failed', 'Failed to delete message template: {error}', { error: getText(error && error.message, String(error)) })); }
	}

	async function deleteCurrentEditorRecord() {
		if(!currentEditorRecord) { return; }
		const record = currentEditorRecord;
		closeEditor();
		await deleteRecord(record);
	}

	function bindEditorEvents() {
		const elements = getEditorElements();
		if(elements.description) {
			elements.description.addEventListener('keydown', (event) => {
				if((event.ctrlKey || event.metaKey) && event.key === 'Enter') { event.preventDefault(); saveEditor(); }
				if(event.key === 'Escape') { event.preventDefault(); closeEditor(); }
			});
		}
	}

	try {
		const modularGridModule = await import(new URL(MODULAR_GRID_URL, document.baseURI).href);

		function renderState(value, row) {
			const enabled = rowEnabledValue(row) === '1';
			return modularGridModule.createStatusPill(enabled ? tr('enabled', 'Enabled') : tr('disabled', 'Disabled'), enabled ? 'enabled' : 'disabled');
		}

		function createTemplateActionsPlugin() {
			return {
				name: 'templateActions',
				layoutContributions() {
					return [{ zone: 'toolbar', order: 5, render() {
						const wrapper = document.createElement('div');
						wrapper.className = 'mg-inline-buttons';
						const addButton = createButton('mg-button', tr('add_template', 'Add template'));
						addButton.addEventListener('click', () => openEditor(null));
						wrapper.appendChild(modularGridModule.addControlIcon(addButton, 'plus-lg'));
						return wrapper;
					} }];
				}
			};
		}

		const { createMessageGridTransfer } = await import(new URL(<?= $json($transferUrl) ?>, document.baseURI).href);
		if (!root.isConnected) destroy();
		if (lifetime.signal.aborted) return;
		const transfer = createMessageGridTransfer({
			mg: modularGridModule, endpoint: ENDPOINT_URL, getState: () => grid.getState(),
			signal: lifetime.signal, status, filename: 'templates', formats, exportKeys,
			fieldNames: { type_name: I18N.message_type_id, enabled: I18N.state,
				allowed_transports: I18N.allowed_channels, default_transports: I18N.default_channels,
				languages: I18N.standard_languages, placeholders: I18N.parameters, default_transport: I18N.default_transport },
			labels: I18N, strings: GRID_STRINGS
		});
		let editorInitializationError = '';
		try {
			const modularDialogModule = await import(new URL(MODULAR_DIALOG_URL, document.baseURI).href);
			if (!root.isConnected) destroy();
			if (!lifetime.signal.aborted) initEditorDialog(modularDialogModule);
			if (!lifetime.signal.aborted) bindEditorEvents();
		}
		catch(error) {
			console.error('Message template editor dialog failed:', error);
			editorInitializationError = tr('editor_failed', 'Message template editor failed: {error}', { error: getText(error && error.message, String(error)) });
		}
	
		if (lifetime.signal.aborted) return;
		const { AjaxAdapter, ColumnVisibilityPlugin, ModularGrid, SearchPlugin, FiltersPlugin, HeaderMenuPlugin, InfoPlugin, ActionStatusPlugin, InfiniteScrollPlugin, RowActionsPlugin, ResetPlugin, SessionStoragePlugin } = modularGridModule;
		const layout = { type: 'stack', children: [
			{ type: 'zone', key: 'toolbar', className: 'messagehub-panel messagehub-panel--main' },
			{ type: 'zone', key: 'filters', className: 'messagehub-panel messagehub-panel--filters' },
			{ type: 'view', key: 'main', className: 'messagehub-main mg-admin-table-view' },
			{ type: 'zone', key: 'footerInfo', className: 'messagehub-panel messagehub-panel--status' }
		] };
		const adapter = new AjaxAdapter({ url: ENDPOINT_URL, method: 'POST', rowsPath: 'data', totalPath: 'total', fetchOptions: { credentials: 'same-origin', cache: 'no-store', signal: lifetime.signal }, mapRequest(request) {
			const state = grid ? grid.getState() : {};
			const sort = request.sortKey ? [{ key: request.sortKey, dir: request.sortDirection || 'asc', type: 'string' }] : [];
			return { mode: 'page', page: request.page || 1, pageSize: request.pageSize || BATCH_SIZE, search: request.search || '', sort, filters: buildFilterPayload(state.filters || {}) };
		} });
		grid = new ModularGrid(root.querySelector('#messagehub-template-grid'), {
			layout,
			adapter,
			dataMode: 'server',
			server: {
				searchDebounceMs: 220,
				watchStateKeys: ['query', 'filters']
			},
			features: { paging: false },
			strings: GRID_STRINGS,
			pageSize: BATCH_SIZE,
			plugins: [createTemplateActionsPlugin(), ...transfer.plugins, ColumnVisibilityPlugin, SearchPlugin, FiltersPlugin, HeaderMenuPlugin, InfoPlugin, ActionStatusPlugin, InfiniteScrollPlugin, RowActionsPlugin, ResetPlugin, SessionStoragePlugin],
			pluginOptions: {
				...transfer.pluginOptions,
				search: { zone: 'toolbar', order: 10, label: tr('search', 'Search'), placeholder: tr('template_search_placeholder', 'Search message type ID, label or description') },
				filters: { zone: 'filters', order: 10, stateKey: 'filters', showClearButton: true, clearLabel: tr('clear_filters', 'Clear filters'), fields: [
					{ key: 'type_name', label: tr('message_type_id', 'Message type ID'), type: 'text', placeholder: tr('message_type_id', 'Message type ID'), width: 240 },
					{ key: 'label', label: tr('label', 'Label'), type: 'text', placeholder: tr('label', 'Label'), width: 220 },
					{ key: 'languages', label: I18N.standard_languages, type: 'text' },
					{ key: 'default_transport_exact', label: I18N.default_transport, type: 'select', options: TRANSPORT_FILTER_OPTIONS },
					{ key: 'enabled', label: tr('state', 'State'), type: 'select', options: [{ value: '', label: tr('all_states', 'All states') }, { value: '1', label: tr('enabled', 'Enabled') }, { value: '0', label: tr('disabled', 'Disabled') }] }
				] },
				reset: { zone: 'toolbar', order: 20, label: tr('reset', 'Reset'), sections: ['query', 'filters', 'columns', 'selection'] },
				sessionStorage: { key: 'messagehub-template-grid', sections: ['query', 'filters', 'columns'] },
				info: { zone: 'footerInfo', order: 10, displayMode: 'loaded' }, actionStatus: { zone: 'footerInfo', element: status },
				infiniteScroll: {
					threshold: 180,
					pageSize: BATCH_SIZE,
					containerSelector: '.mg-table-scroll'
				},
				rowActions: { headerMenu: { enabled: true, items: [{ type: 'columnVisibility', label: GRID_STRINGS.columns,
					showReset: true, resetLabel: GRID_STRINGS.resetColumns }] }, items: [
					{ key: 'edit', label: tr('edit', 'Edit'), onClick(context) { openEditor(context.row); } },
					{ key: 'delete', label: tr('delete', 'Delete'), isVisible: context => !context.row.fixed, onClick(context) { deleteRecord(context.row); } },
					...transfer.rowActions
				] }
			},
			columns: [
				{ key: 'type_name', label: tr('message_type_id', 'Message type ID'), width: 280, render: value => modularGridModule.createCellLabel(value, { icon: 'file-earmark-text' }) },
				{ key: 'label', label: tr('label', 'Label'), width: 260 },
				{ key: 'description', label: tr('description', 'Description'), width: 420 },
				{ key: 'allowed_transports', label: I18N.allowed_channels, width: 220,
					render: value => modularGridModule.createCellPills(value, {emptyText:I18N.unrestricted_channels}) },
				{ key: 'default_transports', label: I18N.default_channels, width: 200,
					render: value => modularGridModule.createCellPills(value, {emptyText:I18N.no_explicit_channels}) },
				{ key: 'default_transport', label: I18N.default_transport, width: 150, visible: false },
				{ key: 'enabled_label', label: tr('state', 'State'), width: 100, render: renderState },
				{ key: 'languages', label: I18N.standard_languages, width: 145, visible: false,
					render: value => modularGridModule.createCellPills(value ? value.split(', ') : []) },
				{ key: 'parameters', label: I18N.parameters, width: 310, visible: false },
				{ key: 'id', label: tr('id', 'ID'), width: 260, visible: false }
			]
		});
		grid.events.on('data:error', () => { if (!lifetime.signal.aborted) status.textContent = I18N.error; });
		await grid.init();
		const requestedMailing = window.location ? new URL(window.location.href).searchParams.get('mailing') : null;
		if (requestedMailing && /^[a-z0-9._-]{1,160}$/.test(requestedMailing)) grid.setSearch(requestedMailing);
		if (!lifetime.signal.aborted) log(editorInitializationError !== '' ? editorInitializationError : tr('templates_loaded', 'Templates loaded.'));
	} catch (error) {
		if (!lifetime.signal.aborted) {
			console.error('Message template grid initialization failed:', error);
			status.textContent = I18N.error;
		}
		destroy();
	}
})();
</script>
