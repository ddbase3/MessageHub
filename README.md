# MessageHub

**[Build a plugin that sends email with MessageHub](../MessagingFoundation/docs/MessageHub-Integration.md)**

Start with the six files in the tutorial. Once you have injected the example ReportMailer service into your job, queue an email to an approved mailbox or let an account choose its own channels. Pick one call per event.

```php
// Operational email to a configured mailbox
$queueId = $this->reportMailer->queueEmail($approvedMailbox, 'Q1', 'en');

// Alternatively, a personal notification for an authorized user
$ids = $this->reportMailer->notifyUser($recipient, 'Q1', 'en');
```

[Add files or protected document links](../MessagingFoundation/docs/MessageHub-Integration.md#add-attachments)

MessageHub is the BASE3 implementation plugin for protocol-neutral, queue-based message delivery.

It provides the concrete runtime implementation for the contracts defined by `MessagingFoundation`:

* message templates
* message variants
* placeholder-based rendering
* message queue
* retry handling
* delivery log
* delivery recipients
* attachment metadata
* transport discovery
* message definition discovery
* administration displays
* worker jobs
* health checks

MessageHub intentionally does **not** hard-code a concrete mail or notification backend. Real delivery is delegated to discoverable implementations of:

```php
Base3\MessagingFoundation\Api\IMessageTransport
```

This makes MessageHub usable with different delivery protocols and host environments. In an ILIAS-based BASE3 installation, the first concrete transport is usually provided by `Base3IliasLab` as a PHPMailer transport.

---

## 1. Purpose

MessageHub centralizes message handling for BASE3 plugins.

Without MessageHub, every consumer plugin would need to solve the same problems again:

* define message templates
* manage language variants
* replace placeholders
* queue outgoing messages
* retry failed delivery attempts
* log delivery results
* handle delivery metadata
* expose administration tools
* integrate with workers
* decide how to use mail, SMTP, PHPMailer, webhooks, or other protocols

MessageHub provides these concerns once, behind stable contracts.

A consumer plugin should only need to answer:

```text
Which message type do I provide?
Which context values do I render?
Who should receive the message?
Should the message be queued or sent now?
```

MessageHub handles the rest.

---

## 2. Plugin role in the BASE3 architecture

MessageHub is an implementation plugin.

It depends on:

```text
BASE3 Framework APIs
MessagingFoundation contracts
```

It should not depend on:

```text
Base3Ilias
Base3IliasLab
ILIAS APIs
PHPMailer
specific consumer plugins
legacy MailAdministration code
```

The intended split is:

```text
MessagingFoundation
  Defines contracts, DTOs, events, exceptions.

MessageHub
  Implements templates, queue, rendering, delivery, logs, jobs, checks and admin displays.

Base3IliasLab
  Wires project decisions and provides host-specific transports such as PHPMailer.

Consumer plugins
  Provide message type providers and call IMessageService / IMessageRenderer.
```

This keeps MessageHub reusable. The plugin owns messaging mechanics, but not project-specific transport decisions.

---

## 3. Related plugins

### 3.1 MessagingFoundation

`MessagingFoundation` defines the public API used by MessageHub and consumer plugins.

Important contracts include:

```php
Base3\MessagingFoundation\Api\IMessageService
Base3\MessagingFoundation\Api\IMessageQueueService
Base3\MessagingFoundation\Api\IMessageRenderer
Base3\MessagingFoundation\Api\IMessageTransport
Base3\MessagingFoundation\Api\IMessageTransportRegistry
Base3\MessagingFoundation\Api\IMessageTypeDefinition
Base3\MessagingFoundation\Api\IMessageTemplateRepository
Base3\MessagingFoundation\Api\IMessageVariantRepository
Base3\MessagingFoundation\Api\IMessageQueueRepository
Base3\MessagingFoundation\Api\IMessageDeliveryRepository
```

Important DTOs include:

```php
Base3\MessagingFoundation\Dto\Message
Base3\MessagingFoundation\Dto\MessageAddress
Base3\MessagingFoundation\Dto\MessageAttachment
Base3\MessagingFoundation\Dto\MessageTemplate
Base3\MessagingFoundation\Dto\MessageVariant
Base3\MessagingFoundation\Dto\QueuedMessage
Base3\MessagingFoundation\Dto\MessageDeliveryResult
```

### 3.2 Base3IliasLab

In the ILIAS installation, `Base3IliasLab` is the project plugin.

It can:

* expose MessageHub displays in the ILIAS administration UI
* provide the `PhpMailerMessageTransport`
* configure default messaging settings
* decide which transport is active
* apply project-specific visibility and access rules

The PHPMailer transport belongs in `Base3IliasLab` because PHPMailer is available through the host installation and is therefore a project/host decision, not a MessageHub dependency.

### 3.3 MessageHubDemo

`MessageHubDemo` is a small consumer plugin used to verify the complete MessageHub chain.

It provides:

```php
MessageHubDemo\Message\DemoWelcomeMessageTypeDefinition
MessageHubDemo\Display\MessageHubDemoAdminDisplay
```

It demonstrates how another plugin can:

* provide a message type
* render a message
* add recipients
* enqueue the message
* optionally send immediately

---

## 4. Directory structure

Typical MessageHub structure:

```text
MessageHub/
├── README.md
├── VERSION
├── assets/
│   └── messagehub/
├── docs/
├── lang/
│   └── Administration/
│       ├── de.ini
│       └── en.ini
├── src/
│   ├── MessageHubPlugin.php
│   ├── Check/
│   │   └── MessageHubCheck.php
│   ├── Display/
│   │   ├── AdminDisplayTrait.php
│   │   ├── MessageDeliveryLogAdminDisplay.php
│   │   ├── MessageQueueAdminDisplay.php
│   │   ├── MessageTemplateAdminDisplay.php
│   │   ├── MessageTransportAdminDisplay.php
│   │   └── MessageVariantAdminDisplay.php
│   ├── Job/
│   │   ├── MessageDeliveryCleanupJob.php
│   │   └── MessageQueueWorkerJob.php
│   ├── Repository/
│   │   ├── DatabaseMessageDeliveryRepository.php
│   │   ├── DatabaseMessageQueueRepository.php
│   │   ├── SettingsMessageTemplateRepository.php
│   │   ├── SettingsMessageVariantRepository.php
│   │   ├── DatabaseRepositoryTrait.php
│   ├── Service/
│   │   ├── MessageDeliveryService.php
│   │   ├── MessageIdGenerator.php
│   │   ├── MessageQueueService.php
│   │   ├── MessageRenderer.php
│   │   ├── MessageSerializer.php
│   │   ├── MessageService.php
│   │   ├── MessageTransportRegistry.php
│   │   └── MessageConfiguration.php
│   └── Transport/
│       └── LogMessageTransport.php
└── tpl/
    └── Display/
        ├── MessageDeliveryLogAdminDisplay.php
        ├── MessageQueueAdminDisplay.php
        ├── MessageTemplateAdminDisplay.php
        ├── MessageTransportAdminDisplay.php
        └── MessageVariantAdminDisplay.php
```

Only PHP classes under `src/` are discovered by the plugin class map. Templates, assets, language files and documentation are loaded by their respective systems.

---

## 5. Plugin initialization

The plugin class is:

```php
Base3\MessageHub\MessageHubPlugin
```

Technical name:

```php
messagehubplugin
```

The plugin registers MessageHub services into the shared BASE3 container.

Important service registrations:

```php

Base3\MessagingFoundation\Api\IMessageIdGenerator
Base3\MessagingFoundation\Api\IMessageTemplateRepository
Base3\MessagingFoundation\Api\IMessageVariantRepository
Base3\MessagingFoundation\Api\IMessageQueueRepository
Base3\MessagingFoundation\Api\IMessageDeliveryRepository

Base3\MessagingFoundation\Api\IMessageRenderer
Base3\MessagingFoundation\Api\IMessageTransportRegistry
Base3\MessagingFoundation\Api\IMessageQueueService
Base3\MessagingFoundation\Api\IMessageService

Base3\MessageHub\Service\MessageDeliveryService
```

The registrations use shared services and `NOOVERWRITE` where replacement should remain possible.

---

## 6. Main concepts

### 6.1 Message type

A message type is a discoverable definition of one kind of message.

Consumer plugins define message types by implementing:

```php
Base3\MessagingFoundation\Api\IMessageTypeDefinition
```

Example technical name:

```php
messagehubdemowelcomemessage
```

A message type provider defines:

* stable technical name
* label
* description
* default subject
* default plain text body
* default HTML body
* available placeholders
* schema

MessageHub does not need to know consumer plugins directly. It discovers message type providers through the class map.

### 6.2 Template

A template identifies a message type and scope.

SettingsStore group: `messaging_templates` (variants are nested per template).

A template contains:

* ID
* message type name
* label
* description
* scope type
* scope ID
* default transport
* enabled flag
* created/updated timestamps

Templates do not contain the actual message body. The body lives in variants.

### 6.3 Variant

A variant contains the actual renderable text for one language.

SettingsStore group: `messaging_templates` (variants are nested per template).

A variant contains:

* ID
* template ID
* language
* subject
* plain text body
* HTML body
* enabled flag
* created/updated timestamps

A template can have multiple variants, for example:

```text
en
de
fr
```

### 6.4 Message

A message is the runtime DTO that is queued or delivered.

Class:

```php
Base3\MessagingFoundation\Dto\Message
```

It contains:

* type name
* subject
* plain text body
* HTML body
* recipients
* attachments
* sender
* reply-to
* metadata

The DTO is immutable. To change it, use helper methods such as:

```php

withRecipients()

withAttachments()
withSender()
withReplyTo()
withMetadata()
```

Example:

```php
$message = $renderer
	->render('messagehubdemowelcomemessage', 'en', $context)
	->withRecipients([
		new MessageAddress('to', 'jane@example.org', 'Jane Doe')
	])
	->withMetadata(
		[
			'consumer_plugin' => 'ExamplePlugin',
			'object_id' => '123'
		]
	);
```

### 6.5 Queue

The queue stores messages before delivery.

Table:

```text
base3_messaging_queue
```

Queue status values:

```text
queued
processing
sent
failed
cancelled
retry_wait
```

The queue prevents every consumer plugin from implementing its own background delivery logic.

### 6.6 Delivery

A delivery is one concrete delivery attempt.

Table:

```text
base3_messaging_deliveries
```

Deliveries record:

* queue ID
* type name
* transport
* subject
* status
* attempt count
* serialized message
* error message
* transport result
* timestamps

### 6.7 Recipients

Recipients are stored per delivery.

Table:

```text
base3_messaging_recipients
```

Recipient types:

```text
to
cc
bcc
```

### 6.8 Attachments

Attachment metadata is stored per delivery.

Table:

```text
base3_messaging_attachments
```

MessageHub stores attachment metadata, not binary content. The transport reads files from the given path at delivery time.

### 6.9 Transport

A transport performs actual delivery.

Contract:

```php
Base3\MessagingFoundation\Api\IMessageTransport
```

Examples:

```text
log
phpmailer
future-webhook
future-sms
future-push
```

MessageHub includes a `LogMessageTransport` for diagnostics. Host-specific real transports should be provided by project plugins.

### 6.10 Message definitions

Extend `Base3\MessagingFoundation\Base\AbstractMessageTypeDefinition`.
The lower-case class name identifies the definition for project composition.
The stable domain ID from `getId()` identifies the template for rendering.
Supply the label, description, schema, placeholders and locale-keyed
`getDefaultVariants()` with subject, body_text, body_html and fallback_flag.
Exactly one locale must be the default. The inherited getDefaultSettings()
provides enabled and default_transport. For a working example see
`MessageHubDemo/src/Message/DemoWelcomeMessageTypeDefinition.php`.
ClassMap discovery requires no installation call or write.

## 7. Database tables

The existing database migration runner discovers MessageHubMigrationProvider.
Step 001 creates operational tables. Step 002 inspects the two legacy configuration
tables once. Manual templates and additional locales are imported. For fixed
definitions only differences from the current defaults are stored, including
previously supplied texts when they differ. Code owns the label and description.
Old tables remain untouched for recovery and have no runtime readers.
Conflicting target records, incomplete tables, duplicate defaults and orphan
variants abort the import. Identical records permit retry after interruption.
Back up the database, settings, migration ledger and plugin tree together before
upgrading. Restore this consistent backup with workers stopped for rollback.

### 7.3 `base3_messaging_queue`

Purpose:

```text
Stores messages waiting for delivery or retry.
```

Important columns:

```text
id
type_name
transport_name
subject
status
priority
attempts
max_attempts
not_before
locked_until
message_json
last_error
created_at
updated_at
processed_at
```

### 7.4 `base3_messaging_deliveries`

Purpose:

```text
Stores delivery attempts and results.
```

Important columns:

```text
id
queue_id
type_name
transport_name
subject
status
attempts
message_json
error_message
result_json
created_at
updated_at
sent_at
```

### 7.5 `base3_messaging_recipients`

Purpose:

```text
Stores recipients for a delivery attempt.
```

Important columns:

```text
id
delivery_id
kind
address
label
```

### 7.6 `base3_messaging_attachments`

Purpose:

```text
Stores attachment metadata for a delivery attempt.
```

Important columns:

```text
id
delivery_id
path
filename
mime_type
inline_flag
content_id
```

---

## 8. Settings

MessageHub uses `ISettingsStore` for editable runtime settings.

### 8.1 Global settings

Group:

```text
messaging
```

Name:

```text
default
```

Example:

```php
[
	'enabled' => true,
	'default_transport' => 'phpmailer',
	'retention_days' => 365
]
```

Important keys:

| Key                 | Meaning                                                   |
| ------------------- | --------------------------------------------------------- |
| `enabled`           | Global messaging switch.                                  |
| `default_transport` | Transport used when no message-specific transport is set. |
| `retention_days`    | Delivery log retention for cleanup jobs.                  |

### 8.2 Transport settings

Group:

```text
messaging_transports
```

Name examples:

```text
phpmailer
log
```

Example PHPMailer settings:

```php
[
	'enabled' => true,
	'mode' => 'mail',
	'from_address' => 'noreply@example.org',
	'from_name' => 'ILIAS',
	'reply_to_address' => '',
	'reply_to_name' => '',
	'smtp_host' => '',
	'smtp_port' => 587,
	'smtp_auth' => true,
	'smtp_username' => '',
	'smtp_password' => '',
	'smtp_secure' => 'tls',
	'debug' => false
]
```

For SMTP mode:

```php
[
	'enabled' => true,
	'mode' => 'smtp',
	'from_address' => 'noreply@example.org',
	'from_name' => 'ILIAS',
	'smtp_host' => 'smtp.example.org',
	'smtp_port' => 587,
	'smtp_auth' => true,
	'smtp_username' => 'smtp-user',
	'smtp_password' => [
		'mode' => 'env',
		'name' => 'SMTP_PASSWORD'
	],
	'smtp_secure' => 'tls',
	'debug' => false
]
```

Secrets should preferably be stored as config value definitions and resolved at runtime by `IConfigValueResolver`.

---

## 9. Admin displays

MessageHub provides several administration displays.

The project plugin decides where these displays are shown.

In `Base3IliasLab`, they are usually exposed under:

```text
Messaging
```

### 9.1 Templates

Technical name:

```text
messagetemplateadmindisplay
```

Purpose:

```text
Manage message templates.
```

Supports:

* list templates
* search templates
* create templates
* edit templates
* delete templates

### 9.2 Variants

Technical name:

```text
messagevariantadmindisplay
```

Purpose:

```text
Manage language-specific message variants.
```

Supports:

* list variants
* search variants
* create variants
* edit variants
* delete variants

### 9.3 Definition metadata in Templates

The Templates grid includes the registered definitions and manual templates. The column selector exposes the built-in languages and declared placeholders. Manual templates have no definition metadata. The separate read-only Message types view and its feature have been removed; definition discovery, stored overrides, and Variants remain unchanged.

### 9.4 Queue

Technical name:

```text
messagequeueadmindisplay
```

Purpose:

```text
Inspect queued, retrying, failed and processed messages.
```

Supports:

* list queue records
* filter by status, transport and type
* cancel messages
* process a batch manually

### 9.5 Deliveries

Technical name:

```text
messagedeliverylogadmindisplay
```

Purpose:

```text
Inspect delivery attempts and transport results.
```

Supports:

* list deliveries
* filter by status, transport and type
* inspect details
* inspect serialized message data
* inspect result metadata

### 9.6 Transports

Technical name:

```text
messagetransportadmindisplay
```

Purpose:

```text
Inspect discoverable transports and edit transport settings.
```

Supports:

* list transports
* show schema
* show active settings
* set default transport
* edit settings JSON

---

## 10. Worker jobs

MessageHub provides discoverable worker jobs.

### 10.1 Queue worker

Class:

```php
Base3\MessageHub\Job\MessageQueueWorkerJob
```

Technical name:

```text
messagequeueworkerjob
```

Purpose:

```text
Claims queued messages and delivers them through the configured transport.
```

The worker processes a batch of queue entries by calling:

```php
Base3\MessageHub\Service\MessageDeliveryService::processBatch()
```

### 10.2 Delivery cleanup

Class:

```php
Base3\MessageHub\Job\MessageDeliveryCleanupJob
```

Technical name:

```text
messagedeliverycleanupjob
```

Purpose:

```text
Deletes old delivery records based on retention_days.
```

Retention is read from:

```text
messaging/default/retention_days
```

---

## 11. Events

MessageHub fires domain events through `IEventManager`.

Events live in `Base3\MessagingFoundation\Event`.

Important events:

```php
Base3\MessagingFoundation\Event\MessageQueuedEvent
Base3\MessagingFoundation\Event\MessageSentEvent
Base3\MessagingFoundation\Event\MessageFailedEvent
```

Typical use cases:

* log additional audit entries
* notify other subsystems
* trigger metrics
* update dashboards
* react to failed delivery
* integrate with monitoring

Example listener registration:

```php
$eventManager->on(
	MessageSentEvent::class,
	function(MessageSentEvent $event): void {
		// react to successful delivery
	}
);
```

Events are synchronous. They should not perform slow unrelated work directly.

---

## 12. Transport model

Transports are discoverable implementations of:

```php
Base3\MessagingFoundation\Api\IMessageTransport
```

A transport must provide:

```php
public static function getName(): string;
public function getLabel(): string;
public function supports(Message $message, array $settings = []): bool;
public function send(Message $message, array $settings = []): MessageDeliveryResult;
public function getSchema(): array;
```

### 12.1 Log transport

MessageHub provides:

```php
Base3\MessageHub\Transport\LogMessageTransport
```

Technical name:

```text
log
```

Purpose:

```text
Diagnostic transport. It logs the message and marks delivery as successful.
```

This transport is useful when no real mail transport should be used.

### 12.2 PHPMailer transport

In ILIAS-based installations, the PHPMailer transport is expected to be provided by:

```php
Base3IliasLab\Messaging\PhpMailerMessageTransport
```

Technical name:

```text
phpmailer
```

PHPMailer is not part of MessageHub itself. It belongs to the project plugin because it depends on the host environment.

---

## 13. Consumer plugin usage

A consumer plugin should not write to MessageHub tables directly.

It should use the public contracts from `MessagingFoundation`.

### 13.1 Define a message type

Extend `Base3\MessagingFoundation\Base\AbstractMessageTypeDefinition`.
The lower-case class name identifies the definition for project composition.
The stable domain ID from `getId()` identifies the template for rendering.
Supply the label, description, schema, placeholders and locale-keyed
`getDefaultVariants()` with subject, body_text, body_html and fallback_flag.
Exactly one locale must be the default. The inherited getDefaultSettings()
provides enabled and default_transport. For a working example see
`MessageHubDemo/src/Message/DemoWelcomeMessageTypeDefinition.php`.
ClassMap discovery requires no installation call or write.

### 13.2 Render and enqueue a message

```php
use Base3\MessagingFoundation\Api\IMessageRenderer;
use Base3\MessagingFoundation\Api\IMessageService;
use Base3\MessagingFoundation\Dto\MessageAddress;

final class ExampleNotificationService {

	public function __construct(
		private readonly IMessageRenderer $messageRenderer,
		private readonly IMessageService $messageService
	) {}

	public function sendWelcomeMessage(string $email, string $name): string {
		$message = $this->messageRenderer
			->render(
				'examplewelcomemessage',
				'en',
				[
					'name' => $name,
					'system_name' => 'BASE3'
				]
			)
			->withRecipients([
				new MessageAddress('to', $email, $name)
			])
			->withMetadata(
				[
					'consumer_plugin' => 'ExamplePlugin'
				]
			);

		return $this->messageService->enqueue($message);
	}
}
```

The returned string is the queue ID.

### 13.3 Send immediately

```php
$queueId = $this->messageService->sendNow($message);
```

This creates a queue record and processes the message immediately.

Use this only when immediate delivery is explicitly desired. For normal runtime behavior, prefer `enqueue()`.

### 13.4 Choose a specific transport

```php
$queueId = $this->messageService->enqueue(
	$message,
	'phpmailer'
);
```

If no transport is provided, MessageHub uses the default transport from:

```text
messaging/default/default_transport
```

---

## 14. Template changes

In the editor, Reset loads the supplied fields for review. Save to persist the change. The fallback locale is selected separately.

## 15. Queue lifecycle

Typical queue lifecycle:

```text
enqueue
  -> queued
  -> worker claims message
  -> processing
  -> transport sends message
  -> sent
```

Failure lifecycle:

```text
enqueue
  -> queued
  -> processing
  -> transport fails
  -> retry_wait
  -> queued again later
  -> processing
  -> failed after max attempts
```

Manual cancellation:

```text
queued/retry_wait
  -> cancelled
```

### 15.1 Claiming

The queue repository claims messages by status and `not_before`.

Ready statuses:

```text
queued
retry_wait
```

The worker moves claimed messages to:

```text
processing
```

### 15.2 Retry behavior

Failed messages are retried until `max_attempts` is reached.

Default behavior:

```text
max_attempts = 3
retry delay = 300 seconds
```

After the last failed attempt, the queue entry becomes:

```text
failed
```

### 15.3 Delivery records

Every delivery attempt creates a delivery record, even failed attempts.

This makes it possible to inspect:

* attempted transport
* serialized message
* recipients
* attachments
* error message
* result metadata
* timestamps

---

## 16. Checks

MessageHub provides a check class:

```php
Base3\MessageHub\Check\MessageHubCheck
```

Technical name:

```text
messagehubcheck
```

The check verifies:

* storage tables can be ensured
* transports are discoverable

Checks are intended for diagnostics and administration.

---

## 17. Installation

### 17.1 Requirements

MessageHub requires:

```text
BASE3 Framework
MessagingFoundation
IDatabase
ISettingsStore
ILogger
IEventManager
IClassMap
```

For ILIAS usage with PHPMailer:

```text
Base3Ilias
Base3IliasLab
PHPMailer available through ILIAS Composer runtime
```

### 17.2 Copy plugin

Copy the plugin directory into the BASE3 plugin location.

In the ILIAS embedded layout used by this project, this is typically:

```text
components/Base3/MessageHub
```

Also ensure that `MessagingFoundation` is installed:

```text
components/Base3/MessagingFoundation
```

### 17.3 Clear or regenerate class map

If class map caching is enabled, clear or regenerate it after installing or updating MessageHub.

The class map must discover:

```text
messagehubplugin
messagequeueworkerjob
messagedeliverycleanupjob
messagehubcheck
messagetemplateadmindisplay
messagevariantadmindisplay
messagequeueadmindisplay
messagedeliverylogadmindisplay
messagetransportadmindisplay
log
```

### 17.4 Apply migrations

The existing database migration runner discovers MessageHubMigrationProvider.
Step 001 creates operational tables. Step 002 inspects the two legacy configuration
tables once. Manual templates and additional locales are imported. For fixed
definitions only differences from the current defaults are stored, including
previously supplied texts when they differ. Code owns the label and description.
Old tables remain untouched for recovery and have no runtime readers.
Conflicting target records, incomplete tables, duplicate defaults and orphan
variants abort the import. Identical records permit retry after interruption.
Back up the database, settings, migration ledger and plugin tree together before
upgrading. Restore this consistent backup with workers stopped for rollback.

## 18. Configuration checklist

### 18.1 Global settings

Ensure:

```text
group: messaging
name: default
```

Example:

```php
[
	'enabled' => true,
	'default_transport' => 'phpmailer',
	'retention_days' => 365
]
```

### 18.2 PHPMailer settings

Ensure:

```text
group: messaging_transports
name: phpmailer
```

Minimum working mail-mode example:

```php
[
	'enabled' => true,
	'mode' => 'mail',
	'from_address' => 'noreply@example.org',
	'from_name' => 'ILIAS',
	'reply_to_address' => '',
	'reply_to_name' => '',
	'smtp_host' => '',
	'smtp_port' => 587,
	'smtp_auth' => true,
	'smtp_username' => '',
	'smtp_password' => '',
	'smtp_secure' => 'tls',
	'debug' => false
]
```

Important:

```text
from_address must not be empty for real PHPMailer delivery.
```

If `from_address` is empty and the message itself has no sender, delivery fails with:

```text
PHPMailer transport needs a from_address setting or message from address.
```

Fix:

```text
Messaging -> Transports -> phpmailer -> Edit settings JSON
```

Set:

```php
'from_address' => 'noreply@example.org'
```

---

## 19. Administration workflow

Recommended first setup:

```text
1. Install MessagingFoundation.
2. Install MessageHub.
3. Install a transport provider, for example Base3IliasLab PHPMailer transport.
4. Clear/regenerate class map.
5. Open Messaging -> Transports.
6. Configure the default transport.
7. Set from_address for PHPMailer.
8. Open Messaging -> Templates and Variants.
11. Adjust texts if needed.
12. Enqueue a test message.
13. Run the queue worker or process a queue batch manually.
14. Check Messaging -> Deliveries.
```

---

## 20. Troubleshooting

### 20.1 Transport not visible

Cause:

```text
The transport class was not discovered by the class map.
```

Check:

* class is under `src/`
* namespace matches path
* class implements `IMessageTransport`
* `getName()` returns a stable lowercase name
* class map cache was cleared/regenerated
* constructor dependencies can be resolved

### 20.2 No default transport

Symptom:

```text
Message transport not found: log
```

or messages are sent through the wrong transport.

Check:

```text
messaging/default/default_transport
```

Set it to:

```text
phpmailer
```

or another available transport.

### 20.3 PHPMailer sender error

Error:

```text
PHPMailer transport needs a from_address setting or message from address.
```

Fix:

Set:

```text
messaging_transports/phpmailer/from_address
```

Example:

```php
'from_address' => 'noreply@example.org'
```

Alternatively, the consumer plugin can set a sender on the message:

```php
$message = $message->withSender(
	'noreply@example.org',
	'ILIAS'
);
```

For normal system behavior, prefer the transport setting.

### 20.4 Message type does not appear

Cause:

```text
The IMessageTypeDefinition was not discovered.
```

Check:

* provider class is under the consumer plugin `src/` directory
* namespace matches file path
* provider implements `IMessageTypeDefinition`
* provider has a stable lowercase `getName()`
* class map cache was cleared/regenerated

Then run:

```text
Messaging -> Templates
```

### 20.5 Template exists but rendering fails

Possible causes:

* template is disabled
* variant is missing
* variant is disabled
* requested language has no variant
* fallback language has no variant
* placeholder context is incomplete

Check:

```text
Messaging -> Templates
Messaging -> Variants
```

### 20.6 Message remains queued

Possible causes:

* worker is not running
* message has `not_before` in the future
* status is `retry_wait`
* transport failed and message is waiting for retry
* queue worker job is inactive or not discovered

Check:

```text
Messaging -> Queue
Messaging -> Deliveries
```

Run manually:

```text
Messaging -> Queue -> Process batch
```

### 20.7 Delivery failed

Check:

```text
Messaging -> Deliveries -> detail
```

Inspect:

* error message
* transport name
* message JSON
* recipients
* attachment paths
* result JSON

For PHPMailer specifically, check:

* `from_address`
* recipient email
* mail mode vs SMTP mode
* SMTP credentials
* SMTP host and port
* attachment readability
* server mail configuration

---

## 21. Design decisions

### 21.1 Why queue-first?

The queue is central because message delivery is a cross-cutting concern.

If MessageHub did not provide a queue, every consumer plugin would likely implement its own queue, retry handling and log table. That would duplicate logic and lead to inconsistent behavior.

MessageHub therefore makes queueing part of the core implementation.

### 21.2 Why not use `IStateStore` for the queue?

The queue is business/domain data and must be searchable, pageable and inspectable.

`IStateStore` is better suited for small operational markers such as locks, cursors or last-run timestamps.

MessageHub therefore uses dedicated database tables for queue and delivery data.

### 21.3 Why string IDs?

MessageHub uses generated string IDs instead of relying on database `insertId()` behavior.

This keeps the implementation portable across host adapters and avoids assumptions about auto-increment behavior.

Example ID prefixes:

```text
tpl_
var_
que_
del_
rcp_
att_
```

### 21.4 Why no legacy migration?

MessageHub is a new BASE3-native implementation.

It intentionally does not migrate old MailAdministration tables and does not use legacy scanners or compatibility adapters.

This allows it to coexist with old mail plugins in the same installation.

### 21.5 Why PHPMailer outside MessageHub?

MessageHub is protocol-neutral.

PHPMailer availability depends on the host/project environment, especially in ILIAS where PHPMailer is available through the ILIAS Composer runtime.

Therefore PHPMailer belongs into a project or host integration plugin such as `Base3IliasLab`.

### 21.6 Why message type providers?

Message type providers allow consumer plugins to declare messages without coupling MessageHub to those plugins.

MessageHub discovers providers and turns them into editable templates.

This keeps the dependency direction clean:

```text
Consumer plugin -> MessagingFoundation
MessageHub -> MessagingFoundation
MessageHub does not depend on Consumer plugin
```

---

## 22. Extension points

### 22.1 Add a new message type

Implement:

```php
Base3\MessagingFoundation\Api\IMessageTypeDefinition
```


### 22.2 Add a new transport

Implement:

```php
Base3\MessagingFoundation\Api\IMessageTransport
```

Example technical names:

```text
webhook
sms
push
matrix
teams
smtp
```

The transport should expose a useful schema through `getSchema()` so administration UIs can display or validate settings.

### 22.3 Add event listeners

Listen to:

```php
MessageQueuedEvent
MessageSentEvent
MessageFailedEvent
```

Use this for side effects such as metrics, monitoring or domain reactions.

### 22.4 Replace repositories

MessageHub repositories are registered behind interfaces.

A project plugin may replace:

```php
IMessageTemplateRepository
IMessageVariantRepository
IMessageQueueRepository
IMessageDeliveryRepository
```

This can be useful for a different database backend or more advanced storage behavior.

### 22.5 Replace renderer

A project can replace:

```php
IMessageRenderer
```

This can be useful for advanced templating, localization or placeholder validation.

---

## 23. Security and privacy notes

MessageHub may store sensitive information in queue and delivery tables.

Examples:

* recipient email addresses
* rendered subjects
* rendered message bodies
* metadata
* attachment paths
* transport errors

Use appropriate retention settings.

Recommended:

```text
retention_days = 365
```

or shorter depending on the project.

Do not store secrets in message metadata.

Transport passwords should not be stored as plain settings values when avoidable. Prefer config value definitions, for example:

```php
[
	'mode' => 'env',
	'name' => 'SMTP_PASSWORD'
]
```

Delivery logs are useful for diagnostics, but they are also operational records that may contain personal data.

---

## 24. Development notes

### 24.1 Coding style

MessageHub follows BASE3 conventions:

* `<?php declare(strict_types=1);`
* one class per PHP file
* namespaces match paths
* constructor injection
* services registered in plugin `init()`
* runtime code depends on interfaces
* discoverable classes use stable lowercase `getName()` values
* displays and templates are kept parallel

### 24.2 Display pattern

Displays usually follow this pattern:

```php
public function getOutput(string $out = 'html', bool $final = false): string {
	if(strtolower($out) === 'json') {
		return $this->handleJson($final);
	}

	return $this->handleHtml();
}
```

HTML is rendered through:

```php
IMvcView
```

JSON requests are read through:

```php
IRequest::getJsonBody()
```

Links are generated with:

```php
ILinkTargetService
```

Assets are resolved with:

```php
IAssetResolver
```

### 24.3 Database usage

Repositories use:

```php
Base3\CoreFoundation\Database\Api\IDatabase
```

They call `connect()` before database work and use `escape()` when constructing SQL.

### 24.4 Logging

MessageHub logs through:

```php
Base3\CoreFoundation\Logger\Api\ILogger
```

Use structured context with a stable scope:

```php
[
	'scope' => 'messagehub'
]
```

---

## 25. Complete consumer example

Follow [ReportMailer](../MessagingFoundation/docs/MessageHub-Integration.md) for all six files, the completion handler and the SMTP smoke test. See [DemoNotificationConsumer](../MessageHubDemo/docs/examples/DemoNotificationConsumer.php) for a tested example using a generated document.

---

## 26. Current limitations

MessageHub currently provides the core messaging mechanics but does not yet include:

* advanced placeholder validation UI
* managed storage for arbitrary local paths
* per-scope template inheritance UI
* tenant-specific transport routing
* transport testing UI
* rich WYSIWYG template editor
* automatic bounce handling
* delivery webhooks
* rate limiting
* advanced worker execution policies

These can be added without changing the core architecture.

---

## 27. Recommended next steps

Useful next improvements:

1. Add sender fields to the demo UI.
2. Add a transport test action to `MessageTransportAdminDisplay`.
3. Add placeholder preview/validation to template and variant displays.
4. Add an execution policy to the queue worker job.
5. Add retention settings UI.
6. Add optional state-store locks around queue worker execution.
7. Add support for attachment storage through a dedicated file storage abstraction.
8. Add per-message priority and delay fields to consumer examples.
9. Add a “render preview” action for templates.
10. Add tests for rendering, queue transitions and retry behavior.

---

## 28. License

MessageHub follows the license policy of the surrounding BASE3 project.

Add the concrete license text or reference here if required by the project:

```text
GPL-3.0
```

---

## 29. Summary

MessageHub provides a BASE3-native messaging implementation.

It is:

* protocol-neutral
* queue-first
* template-based
* variant-aware
* worker-ready
* transport-extensible
* discoverable through BASE3 class map mechanisms
* configurable through `ISettingsStore`
* observable through delivery logs and events
* reusable by consumer plugins through `MessagingFoundation`

Consumer plugins should not implement their own queues or delivery tables. They should provide message type providers and use:

```php
IMessageRenderer
IMessageService
```

MessageHub then handles rendering, queueing, delivery, retrying and logging.


## Documentation

- [Frequently Asked Questions](docs/faq.md)
- [Privacy and data processing](PRIVACY.md)

## Settings navigation ownership

MessageHub contributes its own Messaging root tab. Its child tabs are
Messenger, My notifications, Templates, Variants, Queue,
Deliveries, and Transports, in that order, subject to their own permissions.
Other plugins can contribute their own entries. The standalone Dashboard and Message types tabs
and their displays have been removed. Every MessageHub child implements `IFeature` with its
own `feature/<tab getName()>` permission, evaluated by
`IAuthorizationService`. Its user-facing names, descriptions, and feature labels
are stored exclusively under `MessageHub/lang/Settings/` for all supported
languages. No strings or feature declarations are copied into ClientStack.

The corresponding MessageHub display checks its feature for both HTML and
JSON requests. This does not replace native operation permissions or request
validation. Project-specific demo settings must be contributed by the plugin
which actually owns the demo, not by MessageHub.

## Administration grid conventions


## Referenced documents and queue claims

A MessageAttachment with a source and immutable reference is resolved through
IClassMap at delivery. The source must retain the referenced version while
links are valid and check access to it on every request. SMTP, Sendmail and
PHPMailer receive both a temporary file and an HTTPS link. Text transports
receive the link. Ordinary path attachments still require a readable file
throughout queue processing and do not acquire a platform view.

Deploy all changed plugins together. Run the migrations described above with requests and workers stopped. Keep source endpoints available for the lifetime of sent references.

sendNow and the queue worker use the same conditional claim. A competing
claim or cancellation before the update prevents a second send. This does
not recover abandoned processing locks or ensure exactly-once external delivery.

## Personal notifications

Enable inapp and the required external transports. Grant messengersettingstab and mynotificationssettingstab separately. The former controls delivery and access to the inbox. The latter controls editing preferences. Configure allowed_transports and at least one default_transports entry on a template when restricting personal channels. An email channel is not required. Only one mail provider may be offered at once. With an empty allowlist users can choose among all enabled personal transports available to their account. Only the template or global transport is inherited as default. All enabled global types remain visible, even without destinations. Users may select at most one mail provider. Technical log, null and webhook destinations cannot receive personal messages. A missing usable destination raises an error. When only some selected channels are available the usable subset is queued.

For personal phone or Telegram transports, the administrator must verify ownership outside MessageHub before saving verified_destinations as JSON keyed by native ID, for example {"42":{"address":"+49301234567"}}. Use positive private chat IDs for Telegram. Email comes from the authoritative account. Revoke outdated mappings immediately. No public sign-up or verification code service is provided.

Send a rendered Message without explicit recipients via IMessageService::notify. The application must supply the trusted native ID only. MessageHub verifies the account through IUsermanager, uses the stable authority-scoped native ID for ownership, and resolves current permitted destinations. Renaming a login does not alter selections, inbox ownership or pending delivery. Each active destination gets one queue entry in a batch transaction. An empty personal selection suppresses delivery, reset removes the preference. The worker checks current identity, destination and feature before delivery. Withdrawal cancels that channel. Verification errors enter the normal failure path. Do not retry the whole batch on a single external delivery failure.

The templates, variants, queue, deliveries, mailings, transports, inbox and preferences grids use the installed Vizion report exporters. JSON preserves structured values. CSV flattens scalar values, encodes nested values and protects formula-like strings. Each authorized export is limited to 250 records and 8 MiB of rendered data. Inbox export covers list metadata across the user's own folders and excludes body and documents. Variant export includes the configured plain-text and HTML template bodies, language, identifiers and activation/fallback flags. Queue and delivery exports use only their existing list metadata, including visible subject and diagnostic error text, never the serialized message, attachments or delivery recipient details. The existing display permissions authorize each request independently. Column selection and clipboard are shared through the same ModularGrid plugins. Transports use their registered technical name for selection and inventory export (name, label, activation and default-transport flag). Transport configuration, schemas and summaries are not exportable because they may carry credentials or sensitive free text. Transport settings editing is unchanged.

DatabaseMessageInbox implements MessagingFoundation's IUnreadMessageCount and is bound under that interface as an alias. The personal inbox authorizes each query and excludes archived messages. Its grid publishes base3:messenger-unread on document with the current number after successful loads and null on access denial. It has no dependency on a website header.

## Editor details

The message type list sorts locale codes alphabetically without changing the fallback locale. In the template editor, the direct transport and activation checkbox share a row. Personal channels and description occupy the last row. The variant editor lists the selected definition's tokens and descriptions in an expandable section. Manual templates with no declared placeholders hide the section. Names and descriptions are rendered as text. The demo and KeyHarbor provide the localized explanations in their own Display translations. No additional settings are persisted by these controls.

## Navigation and verification

Both personal tabs declare MessagingSettingsTab as their parent. ClientStack accepts a settings display only as a child of a named settings group. Feature discovery and tab visibility remain independent checks. PersonalNavigationTest exercises the class scanner, feature catalog, SettingsDisplay, TabControlDisplay and direct access after revocation with test identities and a stubbed view. In the variant editor the fallback checkbox uses the same server-side validation as before. On narrow screens the placeholder list follows the language and flags.

## Host authorization and delivery defaults

See [Integrating an embedded host](../MessagingFoundation/docs/MessageHub-Integration.md#integrating-an-embedded-host) for the web and worker authorization contract. In the template editor, the first personal channel allowed becomes a default. Checking Default also allows the channel. The direct transport dropdown controls explicitly addressed messages. Disabled services still need activation under Transports.

## Account lifecycle and migration

Personal settings use one `messaging_preferences` dataset per authority-scoped owner key, with a `templates` map containing each override, including explicit opt-outs. No preference dataset is created on read. Native ID 42 continues to own the same settings, inbox and queued notifications after a login rename.

`IMessageUserDataService::eraseUser($userId)` is the server-side account erasure entry point. The authorized host account deletion operation must quiesce the relevant account and its workers, call this service and complete all other native and plugin deletion operations before releasing the ID for reuse. The service removes personal queue and delivery records, dependent recipients and attachment metadata, all folders of the inbox, all type overrides and verified targets, even records belonging to disabled transports or removed templates. Database deletion rolls back on failure. SettingsStore erasure follows the database transaction; a failure must be retried before account reuse. No automatic native account deletion hook is supplied by MessageHub. No user-facing arbitrary-account erasure endpoint exists.

Migration 004 converts existing login-based personal owner keys to the native ID key. It uses stored legacy identity snapshots and, only when necessary, the native user catalog to attribute old inbox and preference hashes. It preserves selections, read/archive state and direct-address messages. The previous installation's IDs must not already have been reassigned while old account data remained. Resolve any unattributable hashes or conflicting choices against the backup before upgrading. The migration fails before writes in those cases; do not mark it applied manually. Stop requests and workers and back up the operational database, SettingsStore and migration history together. If the stores use separate backends, restore the complete backup on a failed upgrade before retrying.

Integration tests: `test/Integration/AccountIdentityDatabaseTest.php` requires a dedicated empty MySQL/MariaDB schema named with the prefix `base3_test_`. Set `BASE3_MESSAGEHUB_TEST_DB`, `BASE3_TEST_DB_HOST`, `BASE3_TEST_DB_USER` and `BASE3_TEST_DB_PASSWORD`. The test creates fixtures and tables and leaves them in that disposable schema. It exercises migration, login changes, worker authorization, withdrawal, deletion rollback and ID reuse.

## PrivacyDesk owner participation

See [PRIVACY.md](PRIVACY.md#privacydesk-owner-participation) for the request scopes, export projection, and actual retention and processing boundaries. No new required deployment configuration.

### Verification

The owner participant and repository tests live in this module’s `test/` directory. Run PHP lint and the module PHPUnit suite on the supported PHP version; run the existing identity/erasure integration fixture against a dedicated, empty `base3_test_*` MySQL/MariaDB database. Do not run that fixture against production. The supplied archive was checked for ZIP integrity, exact differential scope, repeat extraction, PHP lexical structure and all twelve translation catalogs. PHP and PHPUnit were unavailable in the build environment; execution and concurrent host verification are not certified.

## Mailings

Discoverable mailing definitions use the existing template, variant, recipient preference, queue and transport services. See [Mailings](docs/mailings.md), [administration](docs/mailing-administration.md), [development](docs/mailing-development.md), [architecture](docs/mailing-architecture.md) and [troubleshooting](docs/mailing-troubleshooting.md).

Mailings administration identifies the definition’s source module, shows status and audience assignments with the shared grid pills, and presents the last completed queue-generation run. Template/variant editing remains in the host’s existing settings navigation; no direct links are emitted by the mailing row menu.

Mailings use the ordinary personal notification channel policy without an email-only filter. Regular queue identity is scoped to the mailing, run, account owner and transport, preserving accepted queue IDs on resumed runs. The timing column shows the actual configured policy field values with their schema labels using UiFoundation’s shared JobExecutionPolicySummary (also used by DataDock). The Templates grid presents the permitted and explicit default personal channels separately from the technical default for direct dispatch.

The mailing runtime requires IAudienceCatalog from Core (or the application's
authoritative implementation of the same contract) and uses ClientStack's shared
IAudienceEditor. Missing composition is an error, not a successful empty mailing
catalog. Embedded ILIAS needs no Base3Backend. Recipient-specific Messenger decisions
are made by its native host IAuthorizationService for the verified recipient.
