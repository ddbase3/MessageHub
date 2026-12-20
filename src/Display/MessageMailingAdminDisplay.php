<?php declare(strict_types=1);

namespace Base3\MessageHub\Display;

use Base3\CoreFoundation\Api\{IClassMap,IRequest,IMvcView,IAssetResolver,IModuleRegistry,IDisplay};
use Base3\CoreFoundation\LinkTarget\Api\ILinkTargetService;
use Base3\CoreFoundation\Session\Api\ISession;
use Base3\CoreFoundation\State\Api\IStateStore;
use Base3\CoreFoundation\Usermanager\Api\IAudienceCatalog;
use Base3\MessageHub\Service\{MailingConfiguration,MailingRecipients,MailingService,NotificationPreferences};
use Base3\MessageHub\Job\MessageHubMailingWorkerJob;
use Base3\MessageHub\SettingsTab\MessagemailingadminSettingsTab;
use Base3\UiFoundation\Api\{IAudienceEditor,IAudienceEditorView};
use Base3\CoreFoundation\Translation\Api\ITranslation;
use Base3\UiFoundation\Settings\AudienceSummary;
use Throwable;

final class MessageMailingAdminDisplay implements IDisplay {
	use MessageGridTrait;

	private const EXPORT_FIELDS = ['id','label','description','plugin','enabled','policy','policy_data_text','audience','last','status'];
	private const CSRF = 'messagehub.mailings.csrf';

	public function __construct(
		private readonly IClassMap $classMap,
		private readonly IRequest $request,
		private readonly IMvcView $view,
		private readonly IAssetResolver $assets,
		private readonly ILinkTargetService $links,
		private readonly ISession $session,
		private readonly IStateStore $state,
		private readonly IModuleRegistry $modules,
		private readonly NotificationPreferences $preferences,
		private readonly MailingConfiguration $mailings,
		private readonly MailingRecipients $recipients,
		private readonly MailingService $service,
		private readonly IAudienceCatalog $catalog,
		private readonly IAudienceEditor $editor,
		private readonly IAudienceEditorView $editorView,
		private readonly ITranslation $translation
	) {}

	public static function getName(): string { return 'messagemailingadmindisplay'; }
	public function setData($data): void {}

	public function getOutput(string $out = 'html', bool $final = false): string {
		if (!headers_sent()) header('Cache-Control: private, no-store');
		try {
			$actor = $this->preferences->current(MessagemailingadminSettingsTab::getName());
		} catch (Throwable) {
			http_response_code(403);
			return '';
		}
		if (!$this->session->started()) {
			http_response_code(403);
			return '';
		}
		$token = $this->session->get(self::CSRF, '');
		if ($out === 'json') {
			try {
				if ($this->request->server('REQUEST_METHOD', '') === 'GET') {
					$data = $this->request->allGet();
					$data['sort'] = [['key'=>$data['sort'] ?? '', 'dir'=>$data['direction'] ?? 'asc']];
					return $this->json($this->listPage($this->normalizeListRequest($data)), $final);
				}
				$data = $this->request->getJsonBody();
				if ($this->request->server('REQUEST_METHOD', '') !== 'POST' || !is_string($token) || strlen($token) !== 64
					|| !is_string($data['csrf'] ?? null) || !hash_equals($token, $data['csrf'])) {
					http_response_code(403);
					return $this->json(['ok'=>false], $final);
				}
				return $this->json($this->action($data, (string)$actor->id, $token), $final);
			} catch (Throwable) {
				http_response_code(400);
				return $this->json(['ok'=>false], $final);
			}
		}
		if (!is_string($token) || strlen($token) !== 64) {
			$token = bin2hex(random_bytes(32));
			$this->session->set(self::CSRF, $token);
		}
		$editorAssets = $this->editorView->assets();
		$this->view->setPath(dirname(__DIR__, 2));
		$this->view->loadBricks('Display');
		$this->configureExport();
		$this->view->setTemplate('Display/MessageMailingAdminDisplay.php');
		foreach (['editor_assets'=>$editorAssets,'csrf'=>$token,
			'translations'=>array_merge($this->view->getBricks('messagehub_common'), $this->view->getBricks(self::getName())),
			'grid_strings'=>$this->view->getBricks('clientstack_modulargrid'),
			'dialog_strings'=>$this->view->getBricks('clientstack_modulardialog'),
			'service'=>$this->links->getLink(['name'=>self::getName(),'out'=>'json']),
			'resolve'=>fn($src)=>$this->assets->resolve($src)] as $key=>$value) $this->view->assign($key,$value);
		return $this->view->loadTemplate();
	}

	private function listPage(array $request): array {
		$rows = [];
		$roles = $this->editor->getRoleOptions();
		$criteria = $this->editor->getCriteria();
		$policies = $this->mailings->policyOptions();
		$t = fn(string $key): string => $this->translation->translate('Display', 'authorization_audience_editor', $key);
		// Match the registered src trees used by ClassMap, not the enclosing application directory.
		$sourceRoots = [];
		foreach ($this->modules->getModuleNames() as $name) {
			$root = $this->modules->getModulePath($name);
			if ($root !== null && ($source = realpath($root . '/src')) !== false) {
				$sourceRoots[$name] = rtrim($source, '/\\') . DIRECTORY_SEPARATOR;
			}
		}
		foreach ($this->mailings->definitions() as $id=>$definition) {
			try { $settings = $this->mailings->effective($definition); } catch (Throwable) {
				$settings = ['enabled'=>false,'policy'=>['policy'=>''],'audience'=>[]];
				$invalid = true;
			}
			$file = (new \ReflectionClass($definition))->getFileName();
			$path = $file === false ? false : realpath($file);
			$module = '';
			$matchedLength = 0;
			foreach ($sourceRoots as $name=>$source) {
				if ($path !== false && str_starts_with($path, $source) && strlen($source) > $matchedLength) {
					$module = $name;
					$matchedLength = strlen($source);
				}
			}
			$audience = AudienceSummary::summarize($this->editor->describe($settings['audience']), $roles, $criteria, $t);
			$rows[] = ['id'=>$id,'label'=>$definition->getLabel(),'description'=>$definition->getDescription(),
				'plugin'=>$module,'enabled'=>(int)$settings['enabled'],'policy'=>$settings['policy']['policy'],
				'policy_label'=>$settings['policy']['policy'] === '' ? '' : $this->policyLabel($settings['policy']['policy'], $policies),
				'policy_data_text'=>$this->policyDataText($settings['policy'], $policies),
				'audience'=>$audience['audiences'],'last'=>$this->state->get(MessageHubMailingWorkerJob::key($id,'last')),
				'status'=>!empty($invalid) ? 'error' : $this->state->get(MessageHubMailingWorkerJob::key($id,'status'),'idle')];
			unset($invalid);
		}
		return $this->pageResponse($this->listPageFromRows($rows,$request),$request);
	}

	private function policyLabel(string $id, array $policies): string {
		return $policies[$id]['schema']['title'] ?? $this->translation->translate('Display', self::getName(), $id, $policies[$id]['label'] ?? $id);
	}

	/** Present stored parameters using the discovered schemas and the same translated labels as the editor. */
	private function policyDataText(array $policy, array $policies): string {
		$id = $policy['policy'] ?? '';
		$data = $policy['data'] ?? [];
		$schema = $policies[$id]['schema'] ?? [];
		if ($id === '' || $data === []) return '';
		$t = fn(string $key, string $fallback): string => $this->translation->translate('Display', self::getName(), $key, $fallback);
		$nested = function (array $child) use ($policies): string {
			$id = $child['policy'];
			$title = $this->policyLabel($id, $policies);
			$detail = $this->policyDataText($child, $policies);
			return $title . ($detail === '' ? '' : ' (' . $detail . ')');
		};
		if (($schema['type'] ?? null) === 'array' && isset($schema['items']['properties']['policy'])) {
			return implode('; ', array_map($nested, $data['items'] ?? $data));
		}
		if (isset($schema['properties']['policy'], $schema['properties']['data'])) {
			return $nested($data['item'] ?? $data);
		}
		$parts = [];
		foreach ($data as $key=>$value) {
			if (in_array($key, ['id', 'policy_id'], true)) continue;
			$property = $schema['properties'][$key] ?? [];
			$label = $property['title'] ?? $t((string)$key, (string)$key);
			if (isset($property['enum'], $property['enumNames'])) {
				$index = array_search($value, $property['enum'], true);
				if ($index !== false) $value = $property['enumNames'][$index] ?? $value;
			}
			if (is_array($value) && array_is_list($value) && isset($property['items']['enum'], $property['items']['enumNames'])) {
				$value = implode(', ', array_map(static function ($entry) use ($property) {
					$index = array_search($entry, $property['items']['enum'], true);
					return $index === false ? (string)$entry : ($property['items']['enumNames'][$index] ?? (string)$entry);
				}, $value));
			}
			if (is_bool($value)) {
				$value = $this->translation->translate('Display', 'messagehub_common', $value ? 'true_label' : 'false_label');
			} elseif (!is_scalar($value)) {
				$value = json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
			}
			$parts[] = $label . ': ' . $value;
		}
		return implode('; ', $parts);
	}

	private function action(array $data, string $actor, string $csrf): array {
		$mode = $data['mode'] ?? '';
		if ($mode === 'export') return $this->exportRecords($data);
		$id = $data['id'] ?? '';
		if (!is_string($id)) throw new \InvalidArgumentException();
		$definition = $this->mailings->definition($id);
		$settings = $this->mailings->effective($definition);
		$result = ['ok'=>true];
		switch ($mode) {
			case 'detail':
				return $result + ['settings'=>$settings,'schema'=>$definition->getConfigurationSchema(),'policies'=>$this->mailings->policyOptions(),
					'editor'=>$this->editorView->render($this->editor->describe($settings['audience']),$this->catalog->groupNames(),$this->editor->getCriteria(),$this->editor->getRoleOptions(),MailingAudienceUserSearchScope::getName(),$csrf)];
			case 'select_user':
				return $result + ['editor'=>$this->editorView->render([['kind'=>'user','value'=>'','config'=>'{}']],[],[],[],MailingAudienceUserSearchScope::getName(),$csrf,true)];
			case 'save':
				$value = $data['settings'];
				$value['audience'] = $this->editor->parse($data['rows'],$this->catalog->groupNames(),true);
				$this->mailings->save($id,$value);
				break;
			case 'enable':
			case 'disable':
				$settings['enabled'] = $mode === 'enable';
				$this->mailings->save($id,$settings);
				break;
			case 'recipients':
				$rows = array_values($this->recipients->resolve($id,$settings['audience']));
				$page = max(1,(int)($data['page'] ?? 1));
				return $result + ['total'=>count($rows),'eligible'=>count(array_filter($rows,fn($row)=>$row['reason']==='eligible')),
					'rows'=>array_map(fn($row)=>['id'=>(string)$row['user']->id,'name'=>(string)$row['user']->name,'reason'=>$row['reason']],array_slice($rows,($page-1)*50,50))];
			case 'preview':
			case 'test':
				$user = $this->recipients->user($data['user']);
				$run = bin2hex(random_bytes(16));
				if ($mode === 'test') {
					$accepted = $this->service->queue($definition,$settings['configuration'],$user,$run,time(),'test',$actor);
					if (!$accepted) throw new \RuntimeException();
					break;
				}
				$message = $this->service->render($definition,$settings['configuration'],$user,$run,time(),'preview',$actor);
				return $result + ['subject'=>$message->getSubject(),'body'=>$message->getBodyText(),
					'attachments'=>array_map(fn($item)=>$item->getName(),$message->getAttachments()),
					'reason'=>$this->recipients->reason($id,$user)];
			case 'run':
				$key = MessageHubMailingWorkerJob::key($id,'requested');
				$previous = $this->state->get($key);
				if (is_string($previous) && $previous !== $this->state->get(MessageHubMailingWorkerJob::key($id,'handled'))) break;
				$marker = bin2hex(random_bytes(16));
				$this->state->set($key,$marker);
				$this->state->flush();
				if ($this->state->get($key) !== $marker) throw new \RuntimeException();
				break;
			default: throw new \InvalidArgumentException();
		}
		return $result;
	}
}
