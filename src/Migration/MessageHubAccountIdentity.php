<?php declare(strict_types=1);

namespace Base3\MessageHub\Migration;

use Base3\CoreFoundation\Authorization\Api\IAuthorizationService;
use Base3\CoreFoundation\Database\Api\IDatabase;
use Base3\CoreFoundation\Migration\Api\IDatabaseMigration;
use Base3\CoreFoundation\Migration\Exception\MigrationException;
use Base3\CoreFoundation\Settings\Api\ISettingsStore;
use Base3\CoreFoundation\Usermanager\Api\IUsermanager;
use Base3\CoreFoundation\Usermanager\User;
use Base3\MessageHub\Repository\DatabaseRepositoryTrait;
use Base3\MessageHub\Service\NotificationPreferences;
use Base3\MessagingFoundation\Api\IMessageTemplateRepository;

/** One-time conversion only. Runtime ownership never reads a login. */
final class MessageHubAccountIdentity implements IDatabaseMigration {

	use DatabaseRepositoryTrait;

	public function __construct(
		private readonly IDatabase $database,
		private readonly ISettingsStore $settings,
		private readonly IUsermanager $users,
		private readonly IAuthorizationService $authorization,
		private readonly NotificationPreferences $preferences,
		private readonly IMessageTemplateRepository $templates
	) {}

	public static function getName(): string { return 'messagehubaccountidentity'; }
	public function getVersion(): string { return '004'; }
	public function getDescription(): string { return 'Convert personal messaging ownership to authority and native user ID'; }

	public function up(): void {
		$this->database->connect();
		$authority = $this->authorization->getDefaultAuthority();
		$owners = [];
		$remember = function (string $id, string $login) use (&$owners, $authority): string {
			$key = $this->preferences->ownerKey($id);
			$owners[$key] = $key;
			if ($login !== '') {
				$old = hash('sha256', json_encode([$authority, $id, $login], JSON_THROW_ON_ERROR));
				$owners[$old] = $key;
			}
			return $key;
		};

		// Preflight all personal data before writing anything. Known legacy
		// message identities also recover previous logins after account renames.
		$messages = [];
		$path = '$.metadata.notification_user';
		foreach (['base3_messaging_queue', 'base3_messaging_deliveries'] as $table) {
			foreach ($this->read("SELECT id, JSON_EXTRACT(message_json,'$path') AS identity FROM $table WHERE JSON_EXTRACT(message_json,'$path') IS NOT NULL") as $row) {
				$identity = json_decode((string)$row['identity'], true, 512, JSON_THROW_ON_ERROR);
				if (!is_array($identity) || !is_string($identity['id'] ?? null)
					|| !is_string($identity['owner'] ?? null)) {
					throw new MigrationException('Invalid stored notification identity.');
				}
				$id = $identity['id'];
				$this->preferences->recipient($id);
				$login = $identity['login'] ?? '';
				if (!is_string($login)) throw new MigrationException('Invalid legacy login snapshot.');
				$key = $remember($id, $login);
				if (($owners[$identity['owner']] ?? null) !== $key) {
					throw new MigrationException('Stored notification owner does not match its authority and identity.');
				}
				if (array_key_exists('login', $identity) || $key !== $identity['owner']) {
					$messages[] = [$table, (string)$row['id'], $key];
				}
			}
		}

		$transports = [];
		foreach ($this->settings->getGroup('messaging_transports') as $name => $record) {
			if (!isset($record['verified_destinations']) || $record['verified_destinations'] === '') continue;
			$entries = json_decode((string)$record['verified_destinations'], true, 512, JSON_THROW_ON_ERROR);
			if (!is_array($entries)) throw new MigrationException('Invalid stored verified destinations.');
			$changed = false;
			foreach ($entries as $id => &$entry) {
				if (!is_array($entry)) throw new MigrationException('Invalid stored verified destination.');
				if (!array_key_exists('login', $entry)) continue;
				$this->preferences->recipient((string)$id);
				if (!is_string($entry['login'])) throw new MigrationException('Invalid legacy login snapshot.');
				$remember((string)$id, $entry['login']);
				unset($entry['login']);
				$changed = true;
			}
			unset($entry);
			if ($changed) {
				$record['verified_destinations'] = json_encode((object)$entries, JSON_THROW_ON_ERROR);
				$transports[$name] = $record;
			}
		}

		$inbox = array_column($this->read('SELECT DISTINCT owner_key FROM base3_messaging_inbox'), 'owner_key');
		$stored = $this->settings->getGroup('messaging_preferences');
		$legacy = array_filter($stored, static fn(array $record): bool => !isset($record['templates']));
		if (array_diff($inbox, array_keys($owners)) || $legacy) {
			foreach ($this->users->getAllUsers() as $user) {
				if (!$user instanceof User || trim((string)$user->id) === '' || (string)$user->id === 'internal') continue;
				$remember((string)$user->id, (string)$user->userid);
			}
		}
		if (array_diff($inbox, array_keys($owners))) {
			throw new MigrationException('Cannot attribute all legacy inbox owners. Review the backup and native account directory before upgrading.');
		}

		$updates = [];
		$remove = [];
		if ($legacy) {
			$templateIds = array_keys($this->settings->getGroup('messaging_templates'));
			foreach ($this->templates->listAll() as $template) $templateIds[] = $template->getId();
			$templateIds = array_unique($templateIds);
			foreach ($owners as $old => $key) {
				foreach ($templateIds as $templateId) {
					$oldPreference = hash('sha256', $old . '/' . $templateId);
					if (!isset($legacy[$oldPreference])) continue;
					$record = $legacy[$oldPreference];
					if (!is_array($record['channels'] ?? null)) throw new MigrationException('Invalid legacy notification selection.');
					$account = $updates[$key] ?? $stored[$key] ?? ['templates' => []];
					$existing = $account['templates'][$templateId] ?? null;
					if ($existing !== null && $existing !== $record) {
						throw new MigrationException('Conflicting legacy notification selections. Review them before upgrading.');
					}
					$account['templates'][$templateId] = $record;
					$updates[$key] = $account;
					$remove[$oldPreference] = true;
				}
			}
			if (array_diff_key($legacy, $remove)) {
				throw new MigrationException('Cannot attribute all legacy notification settings. Review the backup and native account directory before upgrading.');
			}
		}

		if (!$messages && !$transports && !$updates && !array_filter($inbox, fn($old) => $owners[$old] !== $old)) return;

		$this->database->beginTransaction();
		try {
			foreach ($messages as [$table, $id, $key]) {
				$this->execute("UPDATE $table SET message_json=JSON_SET(JSON_REMOVE(message_json,'{$path}.login'),'{$path}.owner',"
					. $this->quote($key) . ') WHERE id=' . $this->quote($id));
			}
			foreach ($inbox as $old) {
				if ($owners[$old] === $old) continue;
				$this->execute('UPDATE base3_messaging_inbox SET owner_key=' . $this->quote($owners[$old]) . ' WHERE owner_key=' . $this->quote($old));
			}
			foreach ($updates as $key => $record) $this->settings->set('messaging_preferences', $key, $record);
			foreach ($transports as $name => $record) $this->settings->set('messaging_transports', $name, $record);
			foreach (array_keys($remove) as $key) $this->settings->remove('messaging_preferences', $key);
			$this->settings->save();
			$this->database->commit();
		} catch (\Throwable $error) {
			$this->database->rollback();
			throw $error;
		}
	}

	private function read(string $sql): array {
		$rows = $this->database->multiQuery($sql);
		if ($this->database->isError()) throw new MigrationException('Cannot read personal messaging data.');
		return $rows;
	}

	private function execute(string $sql): void {
		$this->database->nonQuery($sql);
		if ($this->database->isError()) throw new MigrationException('Cannot migrate personal messaging data.');
	}
}
