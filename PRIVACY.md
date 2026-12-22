# Privacy and Data Processing in MessageHub

This document describes the privacy-relevant behavior of the MessageHub component itself. MessageHub is the concrete BASE3 messaging implementation for templates, rendering, queue persistence, delivery processing, delivery logs, administration, and protocol-specific transports.

The actual data processed depends on the messages created by consumer plugins and on the transports enabled in the installation.

## Component scope

MessageHub currently provides:

- fixed definitions and SettingsStore changes
- database-backed queue persistence
- database-backed delivery records
- recipient and attachment metadata persistence
- placeholder rendering
- queue processing and retry handling
- transport discovery and settings
- built-in network and local transports
- delivery lifecycle events
- operational logging
- worker jobs
- administration displays
- message definition discovery

Because MessageHub is an implementation plugin, installing and using it can create persistent copies of message content.

## Database tables

The default database implementation creates:

```text
base3_messaging_queue
base3_messaging_deliveries
base3_messaging_recipients
base3_messaging_attachments
```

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

## Queue records contain the complete rendered message

`base3_messaging_queue.message_json` stores the serialized `Message` DTO.

Depending on the message, this can contain:

- message type
- subject
- plain text body
- HTML body
- recipient addresses
- recipient names
- attachment paths and metadata
- sender address and name
- reply-to address and name
- arbitrary metadata

The queue therefore must be treated as a store of potentially personal and confidential communication content.

## Delivery records duplicate the complete message

When MessageHub starts a delivery attempt, it creates a row in `base3_messaging_deliveries` and stores another serialized copy of the message in `message_json`.

The delivery table also stores:

- queue ID
- type name
- transport name
- subject
- delivery status
- attempt count
- error message
- serialized delivery result
- creation, update, and sent timestamps

This means one logical message can exist in both the queue and delivery history at the same time.

## Recipient records

`base3_messaging_recipients` stores recipients separately for delivery diagnostics.

Stored fields include:

- recipient kind such as `to`, `cc`, or `bcc`
- recipient address
- recipient label or name

Depending on the transport, the address can be an email address, phone number, chat ID, topic, or another destination identifier.

## Attachment records

`base3_messaging_attachments` stores attachment metadata, including:

- local file path
- filename
- MIME type
- inline flag
- content ID

MessageHub does not copy the attachment bytes into this table. The path itself can still reveal sensitive server or document information.

Email-capable transports can read the referenced local file when delivery occurs.

## Templates and variants

Template and variant tables can store:

- message type identifiers
- labels and descriptions
- scope values
- default transport names
- language identifiers
- subjects
- plain text bodies
- HTML bodies
- fallback and enabled state

Templates usually contain reusable text, but administrators can place personal or confidential information into them. Stored template content should therefore be protected like other editable application content.

## Message metadata

Message metadata is persisted as part of `message_json` in both queue and delivery records.

Consumers should not place secrets, session identifiers, authentication tokens, or unnecessary personal data into metadata.

If metadata is required for downstream processing, keep it limited to the minimum needed values.

## Queue retention

The current source contains no cleanup operation for `base3_messaging_queue`.

Sent, failed, and cancelled queue rows retain their serialized `message_json` unless another administrative or database process removes them.

This is a significant retention boundary because the queue can contain complete rendered communication content.

A deployment should define an explicit retention policy for completed queue rows if indefinite retention is not intended.

## Delivery retention

MessageHub provides `MessageDeliveryCleanupJob`.

When the job is enabled, it reads:

```text
messaging/default.retention_days
```

and defaults to 365 days when the setting is absent.

The cleanup removes old rows from:

- `base3_messaging_deliveries`
- `base3_messaging_recipients`
- `base3_messaging_attachments`

The job does not remove queue records.

The cleanup job is inactive unless the corresponding job configuration enables it.

## Queue processing and retries

New queue records use a maximum of three attempts in the default repository. Failed delivery uses a retry delay of 300 seconds until the maximum attempt count is reached.

Error messages are stored in the queue `last_error` field and can also be stored in the delivery record and emitted through a failure event.

Provider or transport errors can contain endpoint information, remote error text, recipient references, or other operational details.

## Delivery result persistence

Each transport returns a `MessageDeliveryResult`. MessageHub serializes the complete result into `base3_messaging_deliveries.result_json`.

Built-in transports can store details such as:

- HTTP status codes
- external provider IDs
- message IDs or SIDs
- delivery counts
- transport mode
- short remote response fragments
- exception class name

The generic HTTP webhook can optionally persist up to 500 characters of the remote response body. Slack and Microsoft Teams results include short response text on successful delivery.

These values should be included in the installation's retention and access review.

## External transfers depend on the selected transport

MessageHub itself supports multiple delivery boundaries. Data leaves the application only when an enabled transport performs delivery.

### SMTP and mail transports

The following transports can transmit message content, recipients, and attachments through mail infrastructure:

- `smtp`
- `phpmailer`
- `sendmail`

The concrete processing location depends on the configured SMTP server, local mail transfer agent, PHP mail setup, or PHPMailer mode.

### Generic HTTP webhook

`httpwebhook` can transmit the complete serialized message to an arbitrary configured HTTP or HTTPS endpoint.

By default, the JSON or form payload can include `Message::toArray()`, which contains recipients, body content, attachment metadata, sender fields, reply-to fields, and metadata.

A custom payload can be used to send a smaller set of fields.

### Slack

The Slack Incoming Webhook transport sends message text and optional configured block data to the configured webhook URL.

### Microsoft Teams

The Microsoft Teams transport sends message text or an adaptive card payload to the configured webhook URL.

### ntfy

The ntfy transport sends message text to one or more topics. A message `to` recipient can be interpreted as the ntfy topic name.

### Telegram

The Telegram transport sends message text to chat IDs through the configured Bot API endpoint. Recipient addresses are interpreted as chat IDs unless a default chat ID is used.

### Twilio SMS

The Twilio transport sends message text and recipient telephone numbers to the Twilio API. Provider message SIDs can be stored in delivery results.

### WhatsApp Cloud API

The WhatsApp transport sends message text and normalized recipient telephone numbers to the configured Meta Graph API endpoint. Returned message IDs can be stored in delivery results.

### Log and Null transports

`log` does not perform external delivery through MessageHub. It writes the message type and subject to the configured BASE3 logger.

`null` discards the message successfully without contacting an external provider.

## Transport credentials and settings

Transport settings are stored through `ISettingsStore` under the `messaging_transports` group.

Settings can include sensitive configuration such as:

- SMTP usernames and passwords
- webhook URLs
- bearer tokens
- basic-auth passwords
- Telegram bot tokens
- Twilio auth tokens
- WhatsApp access tokens
- API endpoints
- sender addresses

Several secret-capable settings are resolved through `IConfigValueResolver`. This allows settings to contain a late-resolved reference such as an environment variable instead of the resolved secret itself.

If a fixed secret is stored directly in `ISettingsStore`, MessageHub treats it as ordinary settings data and does not encrypt it itself.

## Transport administration can expose stored settings

`MessageTransportAdminDisplay` returns each transport's stored settings as `settings_json` to its browser UI and renders editable controls from that JSON.

There is no generic password-style masking for fixed secret values in this display.

Therefore, anyone who can access this administration endpoint may be able to view fixed transport secrets stored directly in the settings record.

For sensitive values, prefer indirect ConfigValue definitions and restrict access to the transport administration endpoint.

Transport inventory export and clipboard use the same transport administration authorization on every read. Only registered transport names, labels, activation and default flags are exportable. Raw settings, configuration summaries, schemas, passwords and other credential material are deliberately excluded; this inventory export is not a transport configuration backup. No export artifact is stored by the server. Downloaded files and copied records are outside platform retention and access control.

## HTTP authentication data

The generic HTTP webhook supports bearer and basic authentication. Other transports use provider-specific tokens or credentials.

Resolved credentials are used to construct outbound request headers or provider requests. MessageHub does not intentionally place resolved secret values into delivery result details.

Exception messages from underlying libraries or remote providers can still contain operational information and should be reviewed before broad log exposure.

## TLS verification

HTTP-based transports support a `verify_tls` setting. The shared request layer can disable peer and host verification when this setting is false.

Disabling TLS verification removes an important server-authentication control and can expose message data or credentials to interception. Production installations should keep verification enabled unless a controlled environment explicitly requires otherwise.

## HTTP response handling

The shared HTTP client accepts only HTTP and HTTPS URLs, does not follow redirects, and limits the in-memory response body to 1 MiB.

Individual transports normally persist only selected response fields or short response excerpts.

## Logging

MessageHub writes operational logs through `ILogger`.

The delivery service logs successful deliveries with:

- queue ID
- delivery ID

Failed deliveries additionally log the error message.

The `log` transport records:

- message type
- message subject

Transport exception handling logs the transport name and exception message.

Subjects and errors can contain personal or confidential information. The retention and visibility of the active BASE3 logger should therefore be reviewed as part of the MessageHub deployment.

## PHPMailer debug mode

The PHPMailer transport exposes a `debug` setting. When enabled in SMTP mode, PHPMailer server-level debugging is activated.

SMTP debug output can reveal protocol details and should not be enabled routinely in production environments handling sensitive communication.

## Administration displays

MessageHub provides administration displays for templates, variants, transports, queue records, delivery records and type synchronization. Messenger and My notifications precede the administrative tabs, subject to their existing permissions. The former Dashboard display is no longer available; message storage, retention, recipients and the remaining authorization checks are unchanged.

The delivery detail endpoint can return the complete stored message, recipient list, attachment metadata, provider result, and error information.

These views can expose communication content and operational credentials or configuration. They should be treated as privileged administration functions.

## Authorization boundary

The current MessageHub administration display classes do not inject `IUsermanager`, `IAccesscontrol`, or another component-specific authorization service.

MessageHub therefore does not itself decide which user may access its administration endpoints.

The application that exposes these displays must enforce the intended access policy at its own administration or routing boundary.

## Request-forgery boundary

The current JSON administration actions do not implement a MessageHub-specific CSRF token.

Actions can include:

- template changes
- variant changes
- transport setting changes
- transport enable/disable
- default transport changes
- queue cancellation
- manual queue processing
- message definition discovery

If these routes are exposed in a browser-authenticated environment, the surrounding host must provide the appropriate request-forgery protection.

## Browser session storage

Several MessageHub administration grids use the ClientStack ModularGrid `SessionStoragePlugin`.

The stored grid state includes items such as:

- search query
- filters
- column state

This can preserve search terms and filter values in browser `sessionStorage` for the lifetime of the browser session.

The grid storage does not intentionally store complete message bodies, but users should avoid entering unnecessary personal data into generic search fields.

## Attachment file access

Email-capable transports read attachment files from local paths at delivery time.

MessageHub does not provide a dedicated attachment storage abstraction or access token around those paths. The message producer is responsible for providing a path that the delivery process is allowed to read.

The local file can contain personal or confidential information, and the transport will transmit its contents to the selected mail destination.

## Template rendering and HTML

MessageHub performs direct placeholder substitution. It does not escape context values based on whether they are inserted into plain text, a subject, or an HTML body.

A consumer that inserts untrusted content into an HTML template should ensure that the value is safe for that HTML context.

MessageHub also does not sanitize stored HTML variants before they are sent.

## Message configuration and inbox

Message types and built-in texts are discovered without writes. Administrator edits and manual locales persist in messaging_templates. Removing a definition does not erase its overrides. The administrator must remove obsolete overrides and the old SQL tables under the site's retention policy after the backup and rollback period.

## Events

MessageHub emits queued, sent, and failed events through the BASE3 event manager.

Event listeners can observe:

- queue IDs
- delivery IDs
- failure error messages

Any listener that persists, forwards, or logs event data creates an additional data-processing boundary outside MessageHub.

## Backups and replicas

Database backups can contain full message bodies, recipient addresses, attachment paths, transport results, and template content.

Settings backups can contain transport endpoint definitions and, if fixed values are used, credentials.

Deletion from the live database does not remove copies already stored in backups or replicas. Backup retention should be aligned with the messaging retention policy.

## Data minimization

Consumer plugins should minimize message content before it reaches MessageHub.

Recommended principles include:

- send only required recipient addresses
- avoid unnecessary personal information in subjects
- avoid secrets in message bodies and metadata
- avoid internal identifiers unless required
- use custom webhook payloads when the remote service does not need the complete message
- keep provider response-body storage disabled unless operationally necessary
- avoid fixed plaintext transport secrets where late resolution is available

## Retention checklist

A production deployment should explicitly decide retention for:

- completed queue rows
- failed queue rows
- cancelled queue rows
- delivery records
- recipient records
- attachment metadata
- provider response details
- error messages
- templates and variants
- transport settings
- application logs
- SMTP or mail-server logs
- backups

The built-in delivery cleanup job addresses only delivery, recipient, and attachment history. It does not by itself provide a complete messaging retention policy.

## Messaging Settings navigation authorization

Messaging tabs and feature descriptions are defined within MessageHub, with
translations in `MessageHub/lang/Settings/`. Their feature access decisions
control navigation; MessageHub admin display entry points also check the
matching feature before HTML and JSON operations. This does not alter the
message queue, delivery log, retention periods, or transport recipients.

The frameless ModularGrid zone styling changes only presentation in the
consuming templates. It does not change their data processing, storage,
retention, recipients or network requests.


The ModularGrid zone and footer changes are presentation-only. Existing action and result elements are placed in the grid footer without
copying or persisting their content. Structured results remain visible.
No new network calls, storage, recipients or data retention are introduced.

### ModularGrid presentation update

ModularGrid filter and language-selector captions are integrated into the existing controls. The existing filter values, backend requests, persistence and recipients are unchanged.

### Grid data presentation

The grid category and status indicators now use the shared local ModularGrid presentation functions. Existing records and technical values are unchanged; no new network requests, storage or recipients are introduced.

## Administration grid presentation

The manual Reload caption, control and identity icon do not change provider synchronization, recipients, storage or authorization. Reload still retrieves provider summaries only.

## Referenced documents

Source names, opaque references and filenames are serialized in queue data.
The transport receives a URL, and mail transports also receive file bytes.
Never include access tokens or sensitive identifiers in URLs. External
services can retain links and request previews. File staging uses private
temporary files with deletion in finally. Process termination can leave
temporary data, so protect and clean the host temporary directory.
Document retention, erasure and read authorization belong to the source.

## Fixed message definitions

The definition itself does not store user data. Custom text, additional locales and manual templates can contain personal data. MessageHub stores them in messaging_templates in the application SettingsStore until reset or removal. Include retained legacy data and backups in deletion reviews.

## Personal delivery

Step 003 creates base3_messaging_inbox. It stores subject, text, document links, type, queue ID, receipt and read times, archive state and a pseudonymous owner hash derived from authority and native ID. The same identity is used for one messaging_preferences dataset per account. Hashes are linkable. Login changes leave the account owner unchanged. Migration 004 converts earlier identity keys and removes login snapshots from personal message metadata and verified destinations. The queue contains the original identifiers and delivery addresses. Administrators may hold confirmed numbers and private chat identifiers in messaging_transports. Restrict administrative, backup and database access accordingly.

Only the signed-in authorized owner can read or mutate inbox entries through these displays. Mutations require a session token. Deleting a message removes the inbox copy only. Archive retains it. Reset removes the preference. No automatic expiry is installed for the inbox. The host must invoke IMessageUserDataService::eraseUser during authorized account deletion. This removes account-owned inbox, settings, verified targets, queue and delivery records, including recipient and attachment metadata. The host must stop account activity and drain pending work, retry failures and prevent ID reuse until all deletion operations succeed. DB deletion is transactional; SettingsStore may persist separately. Direct-address messages, source-owned documents, log entries, backups and external copies are outside this erasure method and must be considered separately by site operators. Clipboard and exported files leave platform control. Mail, SMS, Telegram and WhatsApp providers receive message content and recipient identifiers on chosen channels. Assess provider locations, transfers and retention before enabling each. HTTPS links are not access grants. Source owners enforce read access separately. Temporary attachments are removed in normal and exception paths. Process crashes can leave files for system cleanup.

The optional website header uses the same authorized inbox count as the inbox list. After inbox refresh the grid exposes the number to same-document listeners. Base3Template may refresh that count on visible pages every minute. No message content is returned by that endpoint. Unrestricted templates offer all enabled personal channels with verified account targets. Only inherited defaults or an explicit selection are used for delivery.

## PrivacyDesk owner participation

MessageHubPrivacyProvider is discovered through the existing IPrivacyProvider contract. It requires the selected MessageUserDataService and its existing database repositories; it does not depend on PrivacyDesk. The existing `privacydesk.instance_id` and the selected default authorization authority bind every request to the installation.

- Access: account-addressed inbox, queue, delivery, recipient and attachment descriptors, explicit notification choices and verified destinations, including disabled transports and removed templates. Keyset paging uses the existing record identifiers. Raw transport errors/results, arbitrary metadata, local paths and opaque document access references are excluded. Rendered content already intended for the account can contain third-party information and must be considered in the controller's review.
- Portability projection: explicitly selected notification channels only; statutory applicability remains the controller's decision.
- For an approved rectification or objection, specify `MessageHub.scope = notification_choice` and `MessageHub.template_id` in the request parameters; rectification additionally uses `MessageHub.channels`, an explicit list of allowed channels. Objection sets the empty list through the same preference owner. Queued delivery reuses the established destination recheck. An already started external send is not recalled.
- For an approved erasure of a specific owned inbox copy, specify `MessageHub.scope = inbox_copy` and `MessageHub.queue_id`. Repetition is harmless. It does not erase the queue, delivery record or source document.
- Account-wide erasure remains the existing authorized host operation `IMessageUserDataService::eraseUser`, requiring quiescence. General restriction/release, consent evidence, recipient propagation and verified external-subject matching are not certified by these operations. Queue and inbox expiry and legal holds still require a controller-approved policy. Existing delivery retention is unchanged.

No new configuration section, database schema, background job, authorization grant or network transfer is introduced. Files are assembled only by the selected privacy workflow; the owner does not create export archives. A complete native-account projection is not a declaration that all unstructured or external subject data has been identified.

## Administrative list transfer

The Templates view replaces the former read-only Message types view. Under the existing template administration permission, JSON clipboard and JSON/CSV file export include template IDs, labels, descriptions, activation, channels, built-in languages and declared placeholders. Selection is scoped to the current grid instance; the server resolves selected IDs and rejects unknown IDs and non-exportable fields. Export excludes recipients, message content, credentials and variant content. Clipboard and exported files remain outside platform control. No template settings or message data are written by transfer, and removal of the old view does not delete records or definitions.

Variants use the same permission-scoped transfer functions for configured message bodies, identifiers, language and flags. Queue and delivery history transfer only existing list metadata (ID, timestamp, type, status, subject, transport, attempts and diagnostic text). Subject and error text can contain personal data. No delivery detail, recipient list, serialized message or attachment is added to the export. Export is read-only and uses the existing feature authorization on every request. The usual 250-record and 8 MiB limits apply; operators must handle downloaded files and clipboard content under their retention and access policies.

## Mailing integration

Mailing settings include selected native user IDs, audience criteria and scheduling configuration in SettingsStore. StateStore holds per-definition run identifiers, timestamps, cursors (hashed account identity) and request markers. Existing message queue/delivery data include the mailing/run identity and account owner; existing personal notification eligibility is checked again before delivery. Privacy records include explicit native user ID assignments; erasing a referenced account disables and clears that mailing audience to avoid widening compound rules. Other custom criteria may reference identifying data; the data owner must review those separately. No tracking. Policy and run markers are operational records retained until operator cleanup under the deployment retention schedule. Queue and delivery retention follow existing cleanup, while attachment sources own their bytes. SMTP cannot provide general exactly-once delivery after an ambiguous connection failure.

Authorized mailing list, clipboard and export responses now include the existing configured audience assignment labels (including explicit native user IDs and role labels/IDs), rather than only the presence of assignments. The summary does not enumerate membership or perform additional user lookups. The same feature authorization and session checks apply to list and export. No new persistence, recipient or retention is introduced; exported copies remain the administrator’s responsibility.

Mailings use the same permitted and selected personal channels as other notifications, including the internal inbox and enabled external providers. Each accepted regular channel has its own queue identity; previously accepted IDs and associated delivery and inbox records are preserved. No additional recipient directory, persistence or permissions are introduced. Personal channel withdrawal is rechecked before delivery. The timing summary and authorized mailing export include existing configured timing values and translated field labels; the summary is produced by UiFoundation’s read-only JobExecutionPolicySummary with the same projection as before; custom policy configuration may contain identifiable data and must be reviewed by its owner. No new retention period or export storage is added.

Mailing audience reads, validation and recipient membership use the same host
catalog as BASE3 features. The required runtime binding does not introduce new
persistence or recipients. In embedded ILIAS, the existing authorization adapter
evaluates a verified addressed native user for feature access even when the worker
has no logged-in actor. Native repository RBAC, personal channel selections and
delivery-time withdrawal checks are retained.
