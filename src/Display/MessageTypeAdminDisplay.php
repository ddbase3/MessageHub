<?php declare(strict_types=1);

/***********************************************************************
 * This file is part of MessageHub for BASE3 Framework.
 *
 * MessageHub implements queue-based messaging for BASE3 applications.
 * It manages templates, retries, deliveries and transport discovery.
 * Transport-neutral contracts are defined by MessagingFoundation.
 *
 * Developed by Daniel Dahme
 * Licensed under GPL-3.0
 * https://www.gnu.org/licenses/gpl-3.0.en.html
 *
 * https://base3.de
 * https://github.com/ddbase3/MessageHub
 **********************************************************************/

namespace Base3\MessageHub\Display;

use Base3\CoreFoundation\Usermanager\Permission;
use Base3\CoreFoundation\Authorization\Dto\AuthorizationRequest;
use Base3\CoreFoundation\Authorization\Api\IAuthorizationService;
use Base3\CoreFoundation\Api\IAssetResolver;
use Base3\CoreFoundation\Api\IDisplay;
use Base3\CoreFoundation\Api\IMvcView;
use Base3\CoreFoundation\Api\IRequest;
use Base3\CoreFoundation\LinkTarget\Api\ILinkTargetService;
use Base3\MessageHub\Service\MessageConfiguration;
use Throwable;

final class MessageTypeAdminDisplay implements IDisplay {

	use MessageGridTrait;

	public function __construct(
		private readonly \Base3\CoreFoundation\Api\IClassMap $classMap,
		private readonly IRequest $request,
		private readonly IMvcView $view,
		private readonly IAssetResolver $assetResolver,
		private readonly ILinkTargetService $linkTargetService,
		private readonly MessageConfiguration $configuration,
		private readonly IAuthorizationService $settingsAuthorization
	) {}

	private const EXPORT_FIELDS = ['id', 'name', 'label', 'description', 'languages', 'placeholders'];

	public static function getName(): string {
		return 'messagetypeadmindisplay';
	}

	public function setData($data) {
		// no-op
	}

	public function getOutput(string $out = 'html', bool $final = false): string {
		if (!$this->settingsAuthorization->decide(new AuthorizationRequest(
			$this->settingsAuthorization->getDefaultAuthority(),
			Permission::for('feature', \Base3\MessageHub\SettingsTab\MessagetypeadminSettingsTab::getName())
		))->isAllowed()) {
			http_response_code(403);
			return '';
		}

		$out = strtolower((string) $out);

		if($out === 'json') {
			return $this->handleJson($final);
		}

		return $this->handleHtml();
	}

	public function getHelp(): string {
		$this->view->setPath(dirname(__DIR__, 2));
		$this->view->loadBricks('Display');
		$translations = $this->view->getBricks('message_type_admin_display');

		return trim((string)($translations['help'] ?? ''));
	}

	private function handleHtml(): string {

		$this->view->setPath(dirname(__DIR__, 2));
		$this->view->loadBricks('Display');
		$this->configureExport();
		$commonTranslations = $this->view->getBricks('messagehub_common');
		$commonTranslations = is_array($commonTranslations) ? $commonTranslations : [];
		$translations = $this->view->getBricks('message_type_admin_display');
		$translations = array_merge($commonTranslations, is_array($translations) ? $translations : []);
		$gridStrings = $this->view->getBricks('clientstack_modulargrid');
		$gridStrings = is_array($gridStrings) ? $gridStrings : [];
		$this->view->setTemplate('Display/MessageTypeAdminDisplay.php');
		$this->view->assign('translations', $translations);
		$this->view->assign('grid_strings', $gridStrings);
		$this->view->assign(
			'service',
			$this->linkTargetService->getLink(
				[
					'name' => self::getName(),
					'out' => 'json'
				]
			)
		);
		$this->view->assign('resolve', fn($src) => $this->assetResolver->resolve((string) $src));

		return $this->view->loadTemplate();
	}

	private function handleJson(bool $final): string {
		try {
			if (!headers_sent()) header('Cache-Control: private, no-store');
			if ($this->request->server('REQUEST_METHOD', '') === 'POST') {
				return $this->json($this->exportRecords($this->request->getJsonBody()), $final);
			}
			$payload = $this->request->allGet();
			$payload['sort'] = [['key' => $payload['sort'] ?? 'name', 'dir' => $payload['direction'] ?? 'asc']];
			$request = $this->normalizeListRequest($payload);
			return $this->json($this->listPage($request), $final);
		} catch (Throwable) {
			http_response_code(500);
			return $this->json(['ok' => false], $final);
		}
	}

	private function listPage(array $request): array {
		$rows = $this->configuration->summaries();
		foreach ($rows as &$row) {
			$row['id'] = $row['name'];
			$row['parameters'] = implode(', ', array_column($row['placeholders'], 'name'));
		}
		unset($row);
		return $this->pageResponse($this->listPageFromRows($rows, $request), $request);
	}
}
