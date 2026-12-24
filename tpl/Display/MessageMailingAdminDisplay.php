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
$t = $this->_['translations'];
$id = 'mailings_' . bin2hex(random_bytes(8));
$e = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$j = static fn($v): string => json_encode(
	$v,
	JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_THROW_ON_ERROR
);
?>
<link rel="stylesheet" href="<?= $e($resolve('plugin/ClientStack/assets/modulargrid/styles/modulargrid.css')) ?>">
<link rel="stylesheet" href="<?= $e($resolve('plugin/ClientStack/assets/modulardialog/styles/modulardialog.css')) ?>">
<link rel="stylesheet" href="<?= $e($resolve('plugin/ClientStack/assets/schemaform/styles/schemaform.css')) ?>">
<link rel="stylesheet" href="<?= $e($resolve('plugin/MessageHub/assets/mailing-admin.css')) ?>">
<?= $this->_['editor_assets'] ?>
<section id="<?= $id ?>">
	<h3><?= $e($t['title']) ?></h3>
	<div data-grid></div>
	<div role="status" data-status></div>
</section>
<script>
(async () => {
	const root = document.getElementById(<?= $j($id) ?>);
	if (!root || root.dataset.ready) return;
	root.dataset.ready = '1';
	try {
		const {mountMailings} = await import(new URL(<?= $j($resolve('plugin/MessageHub/assets/mailing-admin.js')) ?>, document.baseURI).href);
		await mountMailings(root, {
			endpoint: <?= $j($this->_['service']) ?>,
			csrf: <?= $j($this->_['csrf']) ?>,
			labels: <?= $j($t) ?>,
			strings: <?= $j($this->_['grid_strings']) ?>,
			dialogStrings: <?= $j($this->_['dialog_strings']) ?>,
			formats: <?= $j($this->_['formats']) ?>,
			exportKeys: <?= $j($this->_['export_fields']) ?>,
			mg: await import(new URL(<?= $j($resolve('plugin/ClientStack/assets/modulargrid/index.js')) ?>, document.baseURI).href),
			md: await import(new URL(<?= $j($resolve('plugin/ClientStack/assets/modulardialog/index.js')) ?>, document.baseURI).href),
			schema: await import(new URL(<?= $j($resolve('plugin/ClientStack/assets/schemaform/index.js')) ?>, document.baseURI).href)
		});
	} catch (_) { root.querySelector('[data-status]').textContent = <?= $j($t['error']) ?>; }
})();
</script>
