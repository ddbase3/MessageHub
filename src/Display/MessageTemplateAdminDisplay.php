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
use Base3\CoreFoundation\LinkTarget\Api\ILinkTargetService;
use InvalidArgumentException;
use Base3\MessagingFoundation\Api\IMessageIdGenerator;
use Base3\MessagingFoundation\Api\IMessageTemplateRepository;
use Base3\MessagingFoundation\Api\IMessageTransportRegistry;
use Base3\MessagingFoundation\Dto\MessageTemplate;
use Throwable;

final class MessageTemplateAdminDisplay implements IDisplay {

	use MessageGridTrait;

	private const EXPORT_FIELDS = [
		'id',
		'type_name',
		'label',
		'description',
		'enabled',
		'default_transport',
		'allowed_transports',
		'default_transports',
		'languages',
		'placeholders'
	];

	public function __construct(
		private readonly IClassMap $classMap,
		private readonly IRequest $request,
		private readonly IMvcView $view,
		private readonly IAssetResolver $assetResolver,
		private readonly ILinkTargetService $linkTargetService,
		private readonly IMessageTemplateRepository $templateRepository,
		private readonly IMessageIdGenerator $idGenerator,
		private readonly IMessageTransportRegistry $transportRegistry,
		private readonly IAuthorizationService $settingsAuthorization
	) {}

	public static function getName(): string { return 'messagetemplateadmindisplay'; }
	public function setData($data) {}
	public function getHelp(): string {
		$this->view->setPath(dirname(__DIR__, 2));
		$this->view->loadBricks('Display');
		$translations = $this->view->getBricks('message_template_admin_display');

		return is_array($translations) && trim((string)($translations['help'] ?? '')) !== ''
			? (string)$translations['help']
			: 'Message template administration.';
	}
	public function getOutput(string $out = 'html', bool $final = false): string {
		if (!$this->settingsAuthorization->decide(
			new AuthorizationRequest(
				$this->settingsAuthorization->getDefaultAuthority(),
				Permission::for('feature', \Base3\MessageHub\SettingsTab\MessagetemplateadminSettingsTab::getName())
			)
		)->isAllowed()) {
			http_response_code(403);
			return '';
		}
		return strtolower($out) === 'json' ? $this->handleJson($final) : $this->handleHtml();
	}

	private function handleHtml(): string {
		$this->view->setPath(dirname(__DIR__, 2));
		$this->view->loadBricks('Display');
		$commonTranslations = $this->view->getBricks('messagehub_common');
		$commonTranslations = is_array($commonTranslations) ? $commonTranslations : [];
		$translations = $this->view->getBricks('message_template_admin_display');
		$translations = array_merge($commonTranslations, is_array($translations) ? $translations : []);
		$gridStrings = $this->view->getBricks('clientstack_modulargrid');
		$gridStrings = is_array($gridStrings) ? $gridStrings : [];
		$dialogStrings = $this->view->getBricks('clientstack_modulardialog');
		$dialogStrings = is_array($dialogStrings) ? $dialogStrings : [];
		$this->view->setTemplate('Display/MessageTemplateAdminDisplay.php');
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
		$this->view->assign('transport_options', $this->getTransportOptions($translations));
		return $this->view->loadTemplate();
	}

	private function handleJson(bool $final): string {
		try {
			if (!headers_sent()) {
				header('Cache-Control: private, no-store');
			}
			$payload = $this->request->getJsonBody();
			if(!is_array($payload)) { $payload = []; }
			$mode = (string)($payload['mode'] ?? 'page');
			if ($mode === 'export') {
				if ($this->request->server('REQUEST_METHOD', '') !== 'POST') {
					throw new InvalidArgumentException();
				}
				return $this->json($this->exportRecords($payload), $final);
			}
			if($mode === 'save') {
				$id = trim((string)($payload['id'] ?? ''));
				$existing = null;
				if($id === '') {
					$id = $this->idGenerator->createId('tpl');
				} else {
					$existing = $this->templateRepository->getById($id);
					if($existing === null) { throw new InvalidArgumentException('Message template not found.'); }
				}

				$typeName = $existing !== null ? $existing->getTypeName() : trim((string)($payload['type_name'] ?? ''));
				if($typeName === '') { throw new InvalidArgumentException('Message type ID is required.'); }

				$defaultTransport = trim((string)($payload['default_transport'] ?? ''));
				if($defaultTransport !== '' && $this->transportRegistry->getTransport($defaultTransport) === null) {
					throw new InvalidArgumentException('Unknown default transport: ' . $defaultTransport);
				}

				$allowed = $payload['allowed_transports'] ?? [];
				$defaults = $payload['default_transports'] ?? [];
				if (!is_array($allowed) || !is_array($defaults)) throw new InvalidArgumentException('Invalid transport list.');
				$email = false;
				foreach ($allowed as $name) {
					$kind = $this->transportRegistry->getTransport($name)?->personalDestination();
					if (!$kind || ($kind === 'email' && $email)) throw new InvalidArgumentException('Invalid personal transport.');
					if ($kind === 'email') $email = true;
				}
				$template = new MessageTemplate(
					$id,
					$typeName,
					trim((string)($payload['label'] ?? $typeName)),
					trim((string)($payload['description'] ?? '')),
					$existing !== null ? $existing->getScopeType() : 'global',
					$existing !== null ? $existing->getScopeId() : '',
					$defaultTransport,
					(string)($payload['enabled'] ?? '1') === '1',
					$allowed,
					$defaults
				);
				$this->templateRepository->save($template);
				return $this->json(['ok' => true, 'mode' => 'save', 'id' => $id], $final);
			}
			if($mode === 'delete') {
				$this->templateRepository->delete((string)($payload['id'] ?? ''));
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
			fn(array $listRequest): array => $this->templateRepository->page($listRequest),
			$request
		);
		return $this->pageResponse($page, $request);
	}

	private function getTransportOptions(array $translations = []): array {
		$options = [];

		foreach($this->transportRegistry->getTransports() as $name => $transport) {
			$option = [
				'value' => $name,
				'personal' => $transport->personalDestination(),
				'label' => (string)($translations['transport_label_' . $name] ?? $transport->getLabel()) . ' (' . $name . ')'
			];
			if ($option['personal'] !== '') {
				$option['active'] = filter_var(
					$this->transportRegistry->getTransportSettings($name)['enabled'] ?? false,
					FILTER_VALIDATE_BOOLEAN
				);
			}
			$options[] = $option;
		}

		return $options;
	}
}
