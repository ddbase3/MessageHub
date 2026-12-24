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

final class MessageHubGridBrowserFixture {
	public function __construct(public array $_) {}
	public function render(string $file): void { require $file; }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__) {
	return;
}

if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}

$plugin = dirname(__DIR__, 3);
if (($argv[1] ?? '') === 'tab') {
	$tabs = [];
	foreach (['other', 'messaging'] as $name) {
		$tabs[] = [
			'name' => $name,
			'label' => $name,
			'description' => '',
			'displays' => [
				[
					'name' => $name,
					'label' => $name,
					'description' => '',
					'url' => '/tabs/' . $name,
					'href' => '#' . $name
				]
			]
		];
	}
	(new MessageHubGridBrowserFixture(
		[
			'controlId' => 'mhfixture',
			'tabs' => $tabs,
			'activeTab' => 'other',
			'activeDisplay' => 'other',
			'defaultDisplay' => 'other',
			'activeUrl' => '/tabs/other',
			'initialLoadViaAjax' => false,
			'content' => 'other',
			'emptyMessage' => ''
		]
	))->render($plugin . '/ClientStack/tpl/Display/TabControlDisplay.php');
	exit;
}
$lang = $argv[1] ?? 'de';
if (!preg_match('/^[a-z]{2}$/D', $lang)) exit(1);
if (($argv[2] ?? '') === 'demo') {
	$strings = parse_ini_file($plugin . '/MessageHubDemo/lang/Display/' . $lang . '.ini', true, INI_SCANNER_RAW);
	(new MessageHubGridBrowserFixture(
		[
			'service'=>'/messages.json',
			'typeName'=>'demo',
			'systemName'=>'Demo',
			'demoCode'=>'ABC',
			'translations'=>$strings['messagehub_demo_admin_display']
		]
	))->render($plugin . '/MessageHubDemo/tpl/Display/MessageHubDemoAdminDisplay.php');
	exit;
}
if (in_array($argv[2] ?? '', ['audience', 'single_user'], true)) {
	$single = $argv[2] === 'single_user';
	$catalog = parse_ini_file($plugin . '/ClientStack/lang/Display/' . $lang . '.ini', true, INI_SCANNER_RAW);
	(new MessageHubGridBrowserFixture(
		[
			'rows'=>$single ? [
				[
					'kind'=>'user',
					'value'=>'',
					'config'=>'{}'
				]
			] : [
				[
					'kind'=>'group',
					'value'=>'development',
					'config'=>'{}'
				]
			],
			'groups'=>['development'],
			'criteria'=>[],
			'roleOptions'=>[['id'=>4,'label'=>'Editor']],
			'singleUser'=>$single,
			'translations'=>$catalog['authorization_audience_editor'],
			'userSearchEndpoint'=>'/audience.json',
			'userSearchScope'=>'mailingaudienceusersearchscope',
			'csrf'=>'demo',
			'modularSelectModuleUrl'=>'/plugin/ClientStack/assets/modularselect/index.js'
		]
	))->render($plugin . '/ClientStack/tpl/Display/AuthorizationAudienceEditorView.php');
	exit;
}
[$section, $template] = match ($argv[2] ?? '') {
	'template' => ['message_template_admin_display', 'MessageTemplateAdminDisplay'],
	'variant' => ['message_variant_admin_display', 'MessageVariantAdminDisplay'],
	'queue' => ['message_queue_admin_display', 'MessageQueueAdminDisplay'],
	'delivery' => ['message_delivery_log_admin_display', 'MessageDeliveryLogAdminDisplay'],
	'transport' => ['message_transport_admin_display', 'MessageTransportAdminDisplay'],
	'mailings' => ['messagemailingadmindisplay', 'MessageMailingAdminDisplay'],
	'inbox' => ['messengerdisplay', 'MessengerDisplay'],
	'preferences' => ['mynotificationsdisplay', 'MyNotificationsDisplay'],
	default => ['message_template_admin_display', 'MessageTemplateAdminDisplay']
};
$editorAssets = '';
if (($argv[2] ?? '') === 'mailings') {
	ob_start();
	(new MessageHubGridBrowserFixture(['selectCss'=>'/plugin/ClientStack/assets/modularselect/styles/modularselect.css']))
		->render($plugin . '/ClientStack/tpl/Display/AuthorizationAudienceEditorAssets.php');
	$editorAssets = ob_get_clean();
}
$strings = parse_ini_file($plugin . '/MessageHub/lang/Display/' . $lang . '.ini', true, INI_SCANNER_RAW);
(new MessageHubGridBrowserFixture(
	[
		'resolve' => static fn($path) => '/' . $path,
		'service' => '/messages.json',
		'translations' => array_merge($strings['messagehub_common'], $strings[$section]),
		'transport_options' => [
			[
				'value'=>'smtp',
				'active'=>true,
				'personal'=>'email',
				'label'=>'SMTP'
			],
			[
				'value'=>'inapp',
				'active'=>true,
				'personal'=>'user',
				'label'=>'Messenger'
			],
			[
				'value'=>'sendmail',
				'personal'=>'email',
				'active'=>false,
				'label'=>'Sendmail'
			]
		],
		'transport_filter_options' => [['value'=>'smtp','label'=>'SMTP']],
		'type_filter_options' => [['value'=>'demo','label'=>'Demo']],
		'templateOptions' => [['value'=>'demo','label'=>'Demo'], ['value'=>'other','label'=>'Other']],
		'languageOptions' => [['value'=>'de','label'=>'Deutsch']],
		'selectedLanguage'=>'de',
		'bodyHtmlEditor' => '<textarea id="messagehub-variant-body-html"></textarea>',
		'placeholders' => ['demo' => [['name'=>'user_name','description'=>'Name <b>Test</b>']]],
		'formats' => ['json','csv'],
		'export_fields' => match ($template) {
		'MessageTransportAdminDisplay' => ['name','label','is_enabled','is_default'],
		'MessageMailingAdminDisplay' => [
			'id',
			'label',
			'description',
			'plugin',
			'enabled',
			'policy',
			'policy_data_text',
			'audience',
			'last',
			'status'
		],
		default => ['id']
	},
		'editor_assets' => $editorAssets,
		'schema_translations' => $strings['message_transport_schema'],
		'csrf' => 'demo',
		'dialog_strings' => $strings['clientstack_modulardialog'],
		'grid_strings' => $strings['clientstack_modulargrid']
	]
))->render($plugin . '/MessageHub/tpl/Display/' . $template . '.php');
