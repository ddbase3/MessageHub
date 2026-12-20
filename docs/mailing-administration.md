# Administration

1. Install the patch in a test deployment; refresh the ClassMap through the normal application procedure. No new operational tables are required.
2. Ensure Core and ClientStack provide the shared BASE3 audience catalog, editor and editor view (with the host selecting its existing settings addresses and native role criterion), persistent SettingsStore and StateStore, and a working MasterWorker. Activate both the mailing job and the normal queue job. Enable at least one usable personal transport, for example inapp (Messenger). Email and SMTP are not prerequisites. Existing permissions for Mailings, Templates, Variants and Transports remain separate.
3. Open Messaging > Mailings. Open the mailing settings; set an audience via users, BASE3 groups, native roles/criteria, and logical combinations. Choose an existing timing policy and enter its fields using the visible schema descriptions. Set report parameters and save. An empty audience means no recipients.
4. Configure the corresponding template and language variants in their existing tabs. There are deliberately no direct display links in the mailing row menu. Preview recipients and a test user's content. A test queues messages only for the selected eligible user, using that account’s selected available personal channels. The same channel policy applies to regular execution. It does not mark the regular policy.
5. For a regular run, select Request run or enable automatic scheduling. The request is accepted as an operational marker, not a synchronous send. Monitor the mailing state, Queue and Deliveries. Inspect failures before retrying. A completed generation run may have no eligible recipients; preview the audience and personal channel eligibility before requesting another run.

Configuration example (existing deployment configuration, not a new required file):

    [job]
    messagehubmailingworkerjob.active = 1
    messagehubmailingworkerjob.priority = 1
    messagequeueworkerjob.active = 1

Automatic control is per mailing. A request can deliberately run an inactive mailing. Disabling automatic execution stops future automatic generation; already accepted messages are subject to fresh audience and personal channel checks. Audience changes, including withdrawal, affect queued regular recipients before delivery. Operators must use the existing queue controls to cancel already accepted messages when necessary.

The Templates grid distinguishes the allowed personal channels, explicit default personal channels, and the optional technical default for direct dispatch. An empty allowlist permits all available personal channels. Without explicit default channels the normal template or global transport default is inherited. An explicit personal choice remains authoritative, including an empty selection (opt-out). Existing saved preferences and template overrides are not rewritten during an upgrade; edit or reset a previously saved SMTP selection if necessary. The demo has no code-owned transport requirement.

Before updating from the email-only mailing implementation, stop the worker processes, back up the queue, delivery, inbox and operational settings/state, deploy the patch, and restart both jobs. Already completed runs are not replayed. The queue retains existing accepted record IDs, including unfinished regular runs. Rollback after new deliveries requires a coordinated pre-update snapshot or an operator-reviewed data reconciliation, not merely replacing files.

The standard policy discovery also includes weekly (one or more weekdays), monthly (one or more months, day and time; e.g. January, April, July, October for quarterly runs) and yearly (month, day, time) schedules. Select values using the schema form. Only existing calendar dates are eligible, and missed dates are not automatically replayed. See Core/docs/calendar-job-policies.md for exact timing semantics.
