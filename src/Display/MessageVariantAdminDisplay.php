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

namespace Base3\MessageHub\Display;

use Base3\CoreFoundation\Usermanager\Permission;
use Base3\CoreFoundation\Authorization\Dto\AuthorizationRequest;
use Base3\CoreFoundation\Authorization\Api\IAuthorizationService;
use Base3\CoreFoundation\Api\IAssetResolver;
use Base3\CoreFoundation\Api\IClassMap;
use Base3\CoreFoundation\Api\IDisplay;
use Base3\CoreFoundation\Api\IMvcView;
use Base3\CoreFoundation\Api\IRequest;
use Base3\CoreFoundation\Language\Api\ILanguage;
use Base3\CoreFoundation\LinkTarget\Api\ILinkTargetService;
use Base3\MessagingFoundation\Api\IMessageIdGenerator;
use Base3\MessagingFoundation\Api\IMessageTemplateRepository;
use Base3\MessagingFoundation\Api\IMessageVariantRepository;
use Base3\MessagingFoundation\Dto\MessageVariant;
use InvalidArgumentException;
use Throwable;
use Base3\UiFoundation\Api\IRichTextEditorDisplay;

final class MessageVariantAdminDisplay implements IDisplay {

	use MessageGridTrait;

	private const EXPORT_FIELDS = [
		'id',
		'template_id',
		'type_name',
		'language',
		'subject',
		'body_text',
		'body_html',
		'enabled',
		'fallback'
	];

	public function __construct(
		private readonly IClassMap $classMap,
		private readonly \Base3\MessageHub\Service\MessageConfiguration $configuration,
		private readonly IRequest $request,
		private readonly IMvcView $view,
		private readonly IAssetResolver $assetResolver,
		private readonly ILinkTargetService $linkTargetService,
		private readonly IMessageVariantRepository $variantRepository,
		private readonly IMessageTemplateRepository $templateRepository,
		private readonly IMessageIdGenerator $idGenerator,
		private readonly IRichTextEditorDisplay $richTextEditorDisplay,
		private readonly ILanguage $language,
		private readonly IAuthorizationService $settingsAuthorization
	) {}

	public static function getName(): string { return 'messagevariantadmindisplay'; }
	public function setData($data) {}
	public function getHelp(): string {
		$this->view->setPath(dirname(__DIR__, 2));
		$this->view->loadBricks('Display');
		$translations = $this->view->getBricks('message_variant_admin_display');

		return is_array($translations) && trim((string)($translations['help'] ?? '')) !== ''
			? (string)$translations['help']
			: 'Message variant administration.';
	}
	public function getOutput(string $out = 'html', bool $final = false): string {
		if (!$this->settingsAuthorization->decide(
			new AuthorizationRequest(
				$this->settingsAuthorization->getDefaultAuthority(),
				Permission::for('feature', \Base3\MessageHub\SettingsTab\MessagevariantadminSettingsTab::getName())
			)
		)->isAllowed()) {
			http_response_code(403);
			return '';
		}
		return strtolower($out) === 'json' ? $this->handleJson($final) : $this->handleHtml();
	}

	private function handleHtml(): string {
		$languageOptions = $this->getLanguageOptions();

		$this->view->setPath(dirname(__DIR__, 2));
		$this->view->loadBricks('Display');
		$commonTranslations = $this->view->getBricks('messagehub_common');
		$commonTranslations = is_array($commonTranslations) ? $commonTranslations : [];
		$translations = $this->view->getBricks('message_variant_admin_display');
		$translations = array_merge($commonTranslations, is_array($translations) ? $translations : []);
		$gridStrings = $this->view->getBricks('clientstack_modulargrid');
		$gridStrings = is_array($gridStrings) ? $gridStrings : [];
		$dialogStrings = $this->view->getBricks('clientstack_modulardialog');
		$dialogStrings = is_array($dialogStrings) ? $dialogStrings : [];
		$bodyHtmlEditor = $this->renderBodyHtmlEditor($translations);
		$this->view->setTemplate('Display/MessageVariantAdminDisplay.php');
		$this->configureExport();
		$this->view->assign('translations', $translations);
		$this->view->assign('grid_strings', $gridStrings);
		$this->view->assign('dialog_strings', $dialogStrings);
		$this->view->assign(
			'service',
			$this->linkTargetService->getLink(
				[
					'name' => self::getName(),
					'out' => 'json'
				]
			)
		);
		$this->view->assign('resolve', fn($src) => $this->assetResolver->resolve((string)$src));
		$this->view->assign(
			'placeholders',
			array_column(
				$this->configuration->summaries(),
				'placeholders',
				'name'
			)
		);
		$this->view->assign(
			'templateOptions',
			array_map(
				fn($tpl) => [
					'value' => $tpl->getId(),
					'label' => $tpl->getTypeName() . ' - ' . $tpl->getLabel()
				],
				$this->templateRepository->listAll()
			)
		);
		$this->view->assign('languageOptions', $languageOptions);
		$this->view->assign('selectedLanguage', $this->getSelectedLanguage($languageOptions));
		$this->view->assign('bodyHtmlEditor', $bodyHtmlEditor);
		return $this->view->loadTemplate();
	}

	private function renderBodyHtmlEditor(array $translations): string {
		$htmlBodyLabel = trim((string)($translations['html_body'] ?? ''));
		if($htmlBodyLabel === '') {
			$htmlBodyLabel = 'HTML body';
		}

		$this->richTextEditorDisplay->setData(
			[
				'id' => 'messagehub-variant-body-html',
				'name' => 'body_html',
				'value' => '',
				'class' => 'messagehub-form-textarea messagehub-form-textarea-monospace',
				'rows' => 16,
				'spellcheck' => false,
				'aria_label' => $htmlBodyLabel
			]
		);

		return $this->richTextEditorDisplay->getOutput('html', false);
	}

	private function handleJson(bool $final): string {
		try {
			if (!headers_sent()) {
				header('Cache-Control: private, no-store');
			}
			$payload = $this->request->getJsonBody();
			if(!is_array($payload)) { $payload = []; }
			$mode = (string)($payload['mode'] ?? 'page');
			if (($payload['mode'] ?? '') === 'export') {
				if ($this->request->server('REQUEST_METHOD', '') !== 'POST') {
					throw new InvalidArgumentException();
				}
				return $this->json($this->exportRecords($payload), $final);
			}
			if($mode === 'save') {
				$id = trim((string)($payload['id'] ?? ''));
				if($id === '') { $id = $this->idGenerator->createId('var'); }

				$enabled = (string)($payload['enabled'] ?? '1') === '1';
				$fallback = (string)($payload['fallback'] ?? '0') === '1';

				if($fallback && !$enabled) {
					return $this->json(
						[
							'ok' => false,
							'error' => 'A fallback variant must be enabled.'
						],
						$final
					);
				}

				$variant = new MessageVariant(
					$id,
					trim((string)$payload['template_id']),
					trim((string)($payload['language'] ?? $this->getSelectedLanguage($this->getLanguageOptions()))),
					trim((string)$payload['subject']),
					(string)($payload['body_text'] ?? ''),
					(string)($payload['body_html'] ?? ''),
					$enabled,
					$fallback
				);
				$this->variantRepository->save($variant);
				return $this->json(['ok' => true, 'mode' => 'save', 'id' => $id], $final);
			}
			if($mode === 'delete') {
				$this->variantRepository->delete((string)($payload['id'] ?? ''));
				return $this->json(['ok' => true, 'mode' => 'delete'], $final);
			}
			$request = $this->normalizeListRequest($payload);
			return $this->json($this->listPage($request), $final);
		} catch(Throwable $exception) {
			return $this->json(['ok' => false, 'error' => $exception->getMessage()], $final);
		}
	}

	private function listPage(array $request): array {
		$page = $this->repositoryListPage(
			fn(array $listRequest): array => $this->variantRepository->page($listRequest),
			$request
		);
		return $this->pageResponse($page, $request);
	}

	/**
	 * @return array<int,array{value:string,label:string}>
	 */
	private function getLanguageOptions(): array {
		$options = [];
		$currentLanguage = trim($this->language->getLanguage());

		foreach($this->language->getLanguages() as $language) {
			$language = trim((string)$language);
			if($language === '' || isset($options[$language])) {
				continue;
			}

			$options[$language] = [
				'value' => $language,
				'label' => $language
			];
		}

		if($currentLanguage !== '' && !isset($options[$currentLanguage])) {
			$options = [
				$currentLanguage => [
					'value' => $currentLanguage,
					'label' => $currentLanguage
				]
			] + $options;
		}

		return array_values($options);
	}

	/**
	 * @param array<int,array{value:string,label:string}> $options
	 */
	private function getSelectedLanguage(array $options): string {
		$currentLanguage = trim($this->language->getLanguage());

		foreach($options as $option) {
			if((string)($option['value'] ?? '') === $currentLanguage) {
				return $currentLanguage;
			}
		}

		return isset($options[0]['value']) ? (string)$options[0]['value'] : 'en';
	}
}
