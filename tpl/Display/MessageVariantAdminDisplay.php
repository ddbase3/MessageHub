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
$rootId = 'messagehub_variant_' . bin2hex(random_bytes(8));
$transferUrl = (string)$resolve('plugin/MessageHub/assets/message-grid-transfer.js');
$json = static fn($value): string => json_encode(
	$value,
	JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_THROW_ON_ERROR
);
$templateOptions = is_array($this->_['templateOptions'] ?? null) ? $this->_['templateOptions'] : [];
$languageOptions = is_array($this->_['languageOptions'] ?? null) ? $this->_['languageOptions'] : [];
$selectedLanguage = (string) ($this->_['selectedLanguage'] ?? 'en');
$bodyHtmlEditor = (string) ($this->_['bodyHtmlEditor'] ?? '');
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
	#messagehub-variant-editor { grid-template-columns: minmax(0, 1fr); }
	#messagehub-variant-editor .messagehub-form-row { min-width: 0; grid-template-columns: minmax(0, 1fr); }
	#messagehub-variant-editor :is(input[type=text], select, textarea) { box-sizing: border-box; width: 100%; min-width: 0; }
	.messagehub-variant-options { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); align-items: start; gap: 16px; }
	.messagehub-variant-flags { display: grid; gap: 12px; }
	.messagehub-variant-options details { min-width: 0; }
	.messagehub-variant-options summary { font-size: 13px; font-weight: 600; }
	.messagehub-variant-options dl { margin: 8px 0 0; font-size: 13px; }
	.messagehub-form-label { color: #555; font-size: 12px; font-weight: 600; line-height: 1.3; }
	.messagehub-form-input, .messagehub-form-select, .messagehub-form-textarea { width: 100%; border: 1px solid #cfcfcf; border-radius: 4px; background: #fff; color: #222; font: inherit; font-size: 13px; line-height: 1.4; padding: 7px 9px; }
	.messagehub-form-textarea { min-height: 180px; resize: vertical; }
	.messagehub-form-textarea-monospace { min-height: 260px; font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", "Courier New", monospace; font-size: 12px; white-space: pre; }
	.messagehub-form-hint { color: #666; font-size: 12px; line-height: 1.35; }
	.messagehub-error { display: none; padding: 8px 10px; border: 1px solid #e4b9b9; border-radius: 6px; background: #fff0f0; color: #8a1f1f; font-size: 13px; line-height: 1.4; }
	.messagehub-error.is-visible { display: block; }
	@media (max-width: 720px) { .messagehub-variant-options { grid-template-columns: 1fr; } }
	.messagehub-enabled-field { display: flex; gap: 7px; align-items: center; align-self: center; justify-self: start; cursor: pointer; }
	.messagehub-enabled-field input[type=checkbox] { margin: 0; width: auto; min-height: 0; }
	.messagehub-editor [data-placeholders] summary { cursor: pointer; }
	.messagehub-editor [data-placeholders] dl { display: grid; grid-template-columns: auto 1fr; gap: 6px 12px; overflow-wrap: anywhere; }
	.messagehub-editor [data-placeholders] dd { margin: 0; }
	@media (max-width: 520px) { .messagehub-editor [data-placeholders] dl { grid-template-columns: 1fr; } }
</style>

<div class="messagehub-shell" id="<?= $e($rootId) ?>">
	<h1><?php echo $e($t('title', 'Message variants')); ?></h1>
	<p><?php echo $e($t('lead', 'Language-specific subject, plain text and HTML body variants.')); ?></p>
	<div class="messagehub-grid">
		<div id="messagehub-variant-grid"></div>
		<div id="messagehub-variant-output" class="messagehub-output mg-action-status" role="status"></div>
	</div>
</div>

<div id="messagehub-variant-editor-template" hidden>
	<div id="messagehub-variant-editor" class="messagehub-editor">
		<div id="messagehub-variant-error" class="messagehub-error"></div>
		<input type="hidden" id="messagehub-variant-id" />
		<label class="messagehub-form-row">
			<span class="messagehub-form-label"><?php echo $e($t('template', 'Template')); ?></span>
			<select id="messagehub-variant-template-id" class="messagehub-form-select">
				<?php foreach($templateOptions as $option): ?>
					<option value="<?php echo htmlspecialchars(
						(string) $option['value'],
						ENT_QUOTES
					); ?>"><?php echo htmlspecialchars(
						(string) $option['label'],
						ENT_QUOTES
					); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
		<div class="messagehub-variant-options">
			<div class="messagehub-variant-flags">
				<label class="messagehub-form-row">
					<span class="messagehub-form-label"><?php echo $e(
						$t(
							'language',
							'Language'
						)
					); ?></span>
					<select id="messagehub-variant-language" class="messagehub-form-select">
						<?php foreach($languageOptions as $option): ?>
							<?php $value = (string) ($option['value'] ?? ''); ?>
							<option value="<?php echo htmlspecialchars(
								$value,
								ENT_QUOTES
							); ?>"<?php echo $value === $selectedLanguage ? ' selected' : ''; ?>><?php echo htmlspecialchars(
								(string) ($option['label'] ?? $value),
								ENT_QUOTES
							); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label class="messagehub-enabled-field">
					<input type="checkbox" id="messagehub-variant-enabled" />
					<?= $e($translations['enabled']) ?>
				</label>
				<label class="messagehub-enabled-field">
					<input type="checkbox" id="messagehub-variant-fallback" />
					<?= $e($translations['fallback']) ?>
				</label>
			</div>
			<details data-placeholders hidden>
				<summary><?= $e($translations['parameters']) ?></summary>
				<dl></dl>
			</details>
		</div>
		<label class="messagehub-form-row">
			<span class="messagehub-form-label"><?php echo $e($t('subject', 'Subject')); ?></span>
			<input type="text" id="messagehub-variant-subject" class="messagehub-form-input" autocomplete="off" />
		</label>
		<label class="messagehub-form-row">
			<span class="messagehub-form-label"><?php echo $e(
				$t(
					'plain_text_body',
					'Plain text body'
				)
			); ?></span>
			<textarea id="messagehub-variant-body-text" class="messagehub-form-textarea messagehub-form-textarea-monospace" spellcheck="false"></textarea>
		</label>
		<div class="messagehub-form-row">
			<span class="messagehub-form-label"><?php echo $e($t('html_body', 'HTML body')); ?></span>
			<?php echo $bodyHtmlEditor; ?>
			<span class="messagehub-form-hint"><?php echo $e(
				$t(
					'html_hint',
					'HTML is optional. Leave it empty when only plain text should be stored.'
				)
			); ?></span>
		</div>
	</div>
</div>

<script type="module">
(async function() {
	const root = document.getElementById(<?= $json($rootId) ?>);
	if (!root || root.dataset.ready) return;
	root.dataset.ready = "1";
	const PLACEHOLDERS = <?= json_encode(
		$this->_['placeholders'],
		JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_APOS | JSON_THROW_ON_ERROR
	) ?>;
	const TEMPLATE_OPTIONS = <?php echo json_encode($templateOptions, JSON_UNESCAPED_SLASHES); ?>;
	const LANGUAGE_OPTIONS = <?php echo json_encode(
		$languageOptions,
		JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
	); ?>;
	const SELECTED_LANGUAGE = <?php echo json_encode(
		$selectedLanguage,
		JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
	); ?>;
	const ENDPOINT_URL = <?php echo json_encode($serviceUrl, JSON_UNESCAPED_SLASHES); ?>;
	const MODULAR_GRID_URL = <?php echo json_encode($modularGridJsUrl, JSON_UNESCAPED_SLASHES); ?>;
	const MODULAR_DIALOG_URL = <?php echo json_encode($modularDialogJsUrl, JSON_UNESCAPED_SLASHES); ?>;
	const I18N = <?php echo json_encode($translations, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
	const GRID_STRINGS = <?php echo json_encode($gridStrings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
	const DIALOG_STRINGS = <?php echo json_encode(
		$dialogStrings,
		JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
	); ?>;
	const BATCH_SIZE = 50;
	let grid = null;
	let editorDialog = null;
	let editorContent = null;
	let currentEditorRecord = null;

	const formats = <?= $json($this->_['formats']) ?>;
	const exportKeys = <?= $json($this->_['export_fields']) ?>;
	const status = root.querySelector('#messagehub-variant-output');
	const lifetime = new AbortController();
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
	try {
		function tr(key, fallback, replacements = {}) { let text = String(I18N[key] || fallback || key); Object.entries(replacements).forEach(([name, value]) => { text = text.split('{' + name + '}').join(String(value)); }); return text; }

		function getText(value, placeholder = '-') {
			if(value === null || value === undefined || value === '') { return placeholder; }
			return String(value);
		}

		function apiError(response, fallback) {
			const error = getText(response && response.error, '');
			if(error === 'A fallback variant must be enabled.') { return tr('error_fallback_requires_enabled', 'A fallback variant must be enabled.'); }
			return error !== '' ? error : fallback;
		}

		function getRichTextEditorApi(element) {
			if(!element || !element.base3RichTextEditor || typeof element.base3RichTextEditor !== 'object') {
				return null;
			}

			return element.base3RichTextEditor;
		}

		function setRichTextEditorValue(element, value) {
			const text = value === null || value === undefined ? '' : String(value);
			const api = getRichTextEditorApi(element);

			if(api && typeof api.setValue === 'function') {
				api.setValue(text);
				return;
			}

			if(element) {
				element.value = text;
			}
		}

		function getRichTextEditorValue(element) {
			const api = getRichTextEditorApi(element);

			if(api && typeof api.getValue === 'function') {
				const value = api.getValue();
				return value === null || value === undefined ? '' : String(value);
			}

			return element ? String(element.value || '') : '';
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

		function rowFallbackValue(row) {
			if(row && (row.fallback === 1 || row.fallback === '1' || row.fallback === true)) { return '1'; }
			if(row && typeof row.fallback_label === 'string' && row.fallback_label.toLowerCase() === 'fallback') { return '1'; }
			return '0';
		}

		function getDefaultTemplateId() {
			return TEMPLATE_OPTIONS.length > 0 ? String(TEMPLATE_OPTIONS[0].value || '') : '';
		}

		function ensureLanguageOption(select, value) {
			if(!select || value === '') { return; }
			const exists = Array.from(select.options).some((option) => option.value === value);
			if(exists) { return; }
			const option = document.createElement('option');
			option.value = value;
			option.textContent = value + ' (not available)';
			select.appendChild(option);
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
			const template = document.querySelector('#messagehub-variant-editor-template');
			if(!template) { throw new Error(tr('editor_template_not_found', 'Message variant editor template not found.')); }
			const content = template.querySelector('#messagehub-variant-editor');
			if(!content) { throw new Error(tr('editor_content_not_found', 'Message variant editor content not found.')); }
			content.remove();
			editorContent = content;
			return editorContent;
		}

		function getEditorElements() {
			const root = editorContent;
			return {
				root,
				error: root ? root.querySelector('#messagehub-variant-error') : null,
				id: root ? root.querySelector('#messagehub-variant-id') : null,
				templateId: root ? root.querySelector('#messagehub-variant-template-id') : null,
				language: root ? root.querySelector('#messagehub-variant-language') : null,
				subject: root ? root.querySelector('#messagehub-variant-subject') : null,
				bodyText: root ? root.querySelector('#messagehub-variant-body-text') : null,
				bodyHtml: root ? root.querySelector('#messagehub-variant-body-html') : null,
				enabled: root ? root.querySelector('#messagehub-variant-enabled') : null,
				fallback: root ? root.querySelector('#messagehub-variant-fallback') : null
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
						elements.subject.value = defaults.subject;
						elements.bodyText.value = defaults.body_text;
						setRichTextEditorValue(elements.bodyHtml, defaults.body_html);
						elements.enabled.checked = defaults.enabled !== false;
						elements.fallback.checked = !!defaults.fallback_flag;
					} },
				{ key: 'delete', label: tr('delete', 'Delete'), danger: true, hidden: !isExisting || currentEditorRecord?.fixed === true || Number(currentEditorRecord?.fallback) === 1, async action() { await deleteCurrentEditorRecord(); } },
				{ key: 'cancel', label: tr('cancel', 'Cancel'), action: 'close' },
				{ key: 'save', label: tr('save', 'Save'), primary: true, busyLabel: tr('saving', 'Saving...'), async action() { await saveEditor(); } }
			];
		}

		function initEditorDialog(modularDialogModule) {
			if(editorDialog) { return editorDialog; }
			if(!modularDialogModule || typeof modularDialogModule.createStandardDialog !== 'function') { throw new Error(tr('dialog_unavailable', 'ModularDialog createStandardDialog export not found.')); }
			const content = createEditorContent();
			editorDialog = modularDialogModule.createStandardDialog({
				id: 'messagehub-variant-editor-dialog',
				className: 'messagehub-dialog',
				surfaceClassName: 'messagehub-dialog-surface',
				size: 'large',
				title: tr('dialog_title', 'Message variant'),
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
			if(!editorDialog || !elements.root) { log(tr('editor_unavailable', 'Message variant editor is not available.')); return false; }
			const isExisting = !!record;
			const templateId = isExisting ? getText(record.template_id, getDefaultTemplateId()) : getDefaultTemplateId();
			if(templateId === '') { log(tr('create_template_first', 'Create a template first.')); return false; }
			currentEditorRecord = record;
			clearEditorError();
			editorDialog.execute('setTitle', isExisting ? tr('edit_message_variant', 'Edit message variant') : tr('add_message_variant', 'Add message variant'));
			editorDialog.execute('setButtons', buildEditorButtons(isExisting));
			elements.id.value = isExisting ? getText(record.id, '') : '';
			elements.templateId.value = templateId;
			elements.templateId.disabled = isExisting;
			const panel = elements.root.querySelector('[data-placeholders]');
			panel.open = true;
			const updatePlaceholders = () => {
				const list = panel.querySelector('dl');
				list.replaceChildren();
				const key = elements.templateId.value;
				const items = Object.hasOwn(PLACEHOLDERS, key) ? PLACEHOLDERS[key] : [];
				for (const item of items) {
					const term = document.createElement('dt');
					const token = document.createElement('code');
					token.textContent = '{{' + item.name + '}}';
					term.append(token);
					const meaning = document.createElement('dd');
					meaning.textContent = item.description || item.label || '';
					list.append(term, meaning);
				}
				panel.hidden = !items.length;
			};
			elements.templateId.onchange = updatePlaceholders;
			updatePlaceholders();
			elements.language.disabled = record?.fixed === true;
			const language = isExisting ? getText(record.language, SELECTED_LANGUAGE) : SELECTED_LANGUAGE;
			ensureLanguageOption(elements.language, language);
			elements.language.value = language;
			elements.subject.value = isExisting ? getText(record.subject, '') : '';
			elements.bodyText.value = isExisting ? getText(record.body_text, '') : '';
			setRichTextEditorValue(elements.bodyHtml, isExisting ? getText(record.body_html, '') : '');
			elements.enabled.checked = !isExisting || rowEnabledValue(record) === '1';
			elements.fallback.checked = isExisting && rowFallbackValue(record) === '1';
			editorDialog.open({ source: 'messageVariantEditor', record });
			window.setTimeout(() => { (record?.fixed ? elements.subject : elements.language).focus(); }, 0);
			return true;
		}

		function closeEditor() { if(editorDialog) { editorDialog.close({ source: 'messageVariantEditor' }); } }

		async function saveEditor() {
			const elements = getEditorElements();
			setEditorError('');
			const payload = {
				mode: 'save',
				id: elements.id.value,
				template_id: elements.templateId.value,
				language: elements.language.value || SELECTED_LANGUAGE,
				subject: elements.subject.value,
				body_text: elements.bodyText.value,
				body_html: getRichTextEditorValue(elements.bodyHtml),
				enabled: elements.enabled.checked ? '1' : '0',
				fallback: elements.fallback.checked ? '1' : '0'
			};
			try {
				const response = await postJson(payload);
				if(!response || response.ok !== true) { throw new Error(apiError(response, tr('save_failed', 'Save failed.'))); }
				closeEditor();
				await refreshGrid();
				log(tr('saved_message_variant', 'Saved message variant {language}.', { language: getText(payload.language) }));
			}
			catch(error) { setEditorError(getText(error && error.message, String(error))); }
		}

		async function deleteRecord(row) {
			if(!row || !row.id) { log(tr('missing_message_variant_id', 'Missing message variant id.')); return; }
			if(!window.confirm(tr('delete_variant_confirm', 'Delete variant {language}?', { language: getText(row.language) }))) { return; }
			try { await postJson({ mode: 'delete', id: row.id }); await refreshGrid(); log(tr('deleted_message_variant', 'Deleted message variant {language}.', { language: getText(row.language) })); }
			catch(error) { log(tr('delete_message_variant_failed', 'Failed to delete message variant: {error}', { error: getText(error && error.message, String(error)) })); }
		}

		async function deleteCurrentEditorRecord() {
			if(!currentEditorRecord) { return; }
			const record = currentEditorRecord;
			closeEditor();
			await deleteRecord(record);
		}

		function bindEditorEvents() {
			const elements = getEditorElements();
			[elements.bodyText, elements.bodyHtml, elements.subject].forEach((element) => {
				if(!element) { return; }
				element.addEventListener('keydown', (event) => {
					if((event.ctrlKey || event.metaKey) && event.key === 'Enter') { event.preventDefault(); saveEditor(); }
					if(event.key === 'Escape') { event.preventDefault(); closeEditor(); }
				});
			});
		}

		function renderLanguage(value, row) {
			const stack = document.createElement('div');
			stack.className = 'messagehub-cell-stack';

			const language = document.createElement('div');
			language.className = 'messagehub-cell-main';
			language.textContent = getText(row && row.language, '-');
			stack.appendChild(language);

			if(rowFallbackValue(row) === '1') {
				const fallback = document.createElement('div');
				fallback.className = 'messagehub-cell-sub';
				const pill = modularGridModule.createCellPill(tr('fallback', 'Fallback'), { tone: 'warning' });
				fallback.appendChild(pill);
				stack.appendChild(fallback);
			}

			return stack;
		}

		function renderState(value, row) {
			const enabled = rowEnabledValue(row) === '1';
			return modularGridModule.createStatusPill(enabled ? tr('enabled', 'Enabled') : tr('disabled', 'Disabled'), enabled ? 'enabled' : 'disabled');
		}

		function createVariantActionsPlugin() {
			return {
				name: 'variantActions',
				layoutContributions() {
					return [{ zone: 'toolbar', order: 5, render() {
						const wrapper = document.createElement('div');
						wrapper.className = 'mg-inline-buttons';
						const addButton = createButton('mg-button messagehub-button-primary', tr('add_variant', 'Add variant'));
						addButton.addEventListener('click', () => openEditor(null));
						wrapper.appendChild(modularGridModule.addControlIcon(addButton, 'plus-lg'));
						return wrapper;
					} }];
				}
			};
		}

		const templateFilterOptions = [{ value: '', label: tr('all_templates', 'All templates') }, ...TEMPLATE_OPTIONS.map((option) => { return { value: option.value, label: option.label }; })];
		const languageFilterOptions = [{ value: '', label: tr('all_languages', 'All languages') }, ...LANGUAGE_OPTIONS.map((option) => { return { value: option.value, label: option.label }; })];
		const modularGridModule = await import(new URL(MODULAR_GRID_URL, document.baseURI).href);
		const { createMessageGridTransfer } = await import(new URL(<?= $json($transferUrl) ?>, document.baseURI).href);
		if (!root.isConnected) destroy();
		if (lifetime.signal.aborted) return;
		const transfer = createMessageGridTransfer({
			mg: modularGridModule, endpoint: ENDPOINT_URL, getState: () => grid.getState(),
			signal: lifetime.signal, status, filename: 'variants', formats, exportKeys,
			fieldNames: { type_name: I18N.type, body_text: I18N.plain_text_body, body_html: I18N.html_body, enabled: I18N.state },
			labels: I18N, strings: GRID_STRINGS
		});
		let editorInitializationError = '';
		try {
			const modularDialogModule = await import(new URL(MODULAR_DIALOG_URL, document.baseURI).href);
			if (!root.isConnected) destroy();
			if (lifetime.signal.aborted) return;
			initEditorDialog(modularDialogModule);
			bindEditorEvents();
		}
		catch(error) {
			console.error('Message variant editor dialog failed:', error);
			editorInitializationError = tr('editor_failed', 'Message variant editor failed: {error}', { error: getText(error && error.message, String(error)) });
		}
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
		}, mapResponse(result) {
			if (!result?.ok || !Array.isArray(result.data) || !Number.isInteger(result.total)) throw new Error(I18N.error);
			return { rows: result.data, total: result.total };
		} });
		grid = new ModularGrid(root.querySelector('#messagehub-variant-grid'), {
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
			plugins: [createVariantActionsPlugin(), ...transfer.plugins, ColumnVisibilityPlugin, SearchPlugin, FiltersPlugin, HeaderMenuPlugin, InfoPlugin, ActionStatusPlugin, InfiniteScrollPlugin, RowActionsPlugin, ResetPlugin, SessionStoragePlugin],
			pluginOptions: {
				...transfer.pluginOptions,
				search: { zone: 'toolbar', order: 10, label: tr('search', 'Search'), placeholder: tr('variant_search_placeholder', 'Search type, language, subject or body') },
				filters: { zone: 'filters', order: 10, stateKey: 'filters', showClearButton: true, clearLabel: tr('clear_filters', 'Clear filters'), fields: [
					{ key: 'template_id', label: tr('template', 'Template'), type: 'select', options: templateFilterOptions },
					{ key: 'language', label: tr('language', 'Language'), type: 'select', options: languageFilterOptions },
					{ key: 'subject', label: tr('subject', 'Subject'), type: 'text', placeholder: tr('subject', 'Subject'), width: 240 },
					{ key: 'enabled', label: tr('state', 'State'), type: 'select', options: [{ value: '', label: tr('all_states', 'All states') }, { value: '1', label: tr('enabled', 'Enabled') }, { value: '0', label: tr('disabled', 'Disabled') }] }
				] },
				reset: { zone: 'toolbar', order: 20, label: tr('reset', 'Reset'), sections: ['query', 'filters', 'columns', 'selection'] },
				sessionStorage: { key: 'messagehub-variant-grid', sections: ['query', 'filters', 'columns'] },
				info: { zone: 'footerInfo', order: 10, displayMode: 'loaded' }, actionStatus: { zone: 'footerInfo', element: status },
				infiniteScroll: {
					threshold: 180,
					pageSize: BATCH_SIZE,
					containerSelector: '.mg-table-scroll'
				},
				rowActions: { headerMenu: { enabled: true, items: [{ type: 'columnVisibility', label: GRID_STRINGS.columns,
					showReset: true, resetLabel: GRID_STRINGS.resetColumns }] }, items: [
					{ key: 'edit', label: tr('edit', 'Edit'), onClick(context) { openEditor(context.row); } },
					{ key: 'delete', label: tr('delete', 'Delete'), isVisible: context => !context.row.fixed && !Number(context.row.fallback), onClick(context) { deleteRecord(context.row); } },
					...transfer.rowActions
				] }
			},
			columns: [
				{ key: 'type_name', label: tr('template', 'Template'), width: 220, render: value => modularGridModule.createCellLabel(value, { icon: 'boxes' }) },
				{ key: 'language', label: tr('language', 'Language'), width: 130, render: renderLanguage },
				{ key: 'subject', label: tr('subject', 'Subject'), width: 360 },
				{ key: 'body_text_preview', label: tr('body_preview', 'Body preview'), width: 520 },
				{ key: 'enabled_label', label: tr('state', 'State'), width: 100, render: renderState },
				{ key: 'id', label: tr('id', 'ID'), width: 260, visible: false }
			]
		});
		grid.events.on('data:error', () => { if (!lifetime.signal.aborted) status.textContent = I18N.error; });
		await grid.init();
		const requestedMailing = window.location ? new URL(window.location.href).searchParams.get('mailing') : null;
		if (requestedMailing && /^[a-z0-9._-]{1,160}$/.test(requestedMailing)) grid.setSearch(requestedMailing);
		if (!lifetime.signal.aborted && !grid.getState().data.error) log(editorInitializationError !== '' ? editorInitializationError : tr('variants_loaded', 'Variants loaded.'));
	} catch (error) {
		if (!lifetime.signal.aborted) {
			console.error('MessageHub variant grid initialization failed:', error);
			status.textContent = I18N.error;
		}
		destroy();
	}
})();
</script>
