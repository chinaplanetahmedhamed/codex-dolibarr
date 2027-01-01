# M157 · China Planet Ops shipment writes

Owner Ahmed Hamed. Implementation and release by Codex, 2027-01-02 Asia/Shanghai.
Working checkout codex/customer-home-statements at 20105400170b861a4ee4e9133c46026b8f0b70d8. Integration base cf29182347a07774c02bc98b04f9afd0751ad9d9 matches both hosted Logistics trees for the six checked files. Release branch codex/m157-logistics-rest.
Scope is the existing Logistics API class only. Internal writers can create shipments and partially update by ID or reference. Keep the native audit, customer protection, free time and opt-in email boundary.
Ahmed approved Termius and then specified Live only. No Backup changes, no Live shipment tests. Use the existing Ops DOLAPIKEY in memory without disclosure. Back up and verify the single file before replacement, restore only the guarded original on failure. No schema or configuration changes.

## API contract

Send a flat JSON object with Content-Type application/json and the DOLAPIKEY header. POST /chinaplanetlogisticsapi/shipments requires fk_soc for an active customer in the current entity. An optional project must belong to that customer. Example body `{"fk_soc":10,"ref":"BOT-EXAMPLE","origin_port":"Ningbo"}`. Use a unique ref and check by ref before retrying after an ambiguous timeout. AUTO references use the model's one-second clock.
PUT or PATCH /chinaplanetlogisticsapi/shipments/{id} accepts the rowid or reference. Example body `{"status":8,"date_eta":"2027-02-03","audit_source_type":"carrier_update","audit_customer_visible":1}`. Use an empty string to clear a date. The customer, project and canonical ref are immutable. Audit entries default to public. Send only public-safe content in customer_note and audit_reason_public. Email requires explicit send_status_email=1 on update, permission and a published transition. A status_email warning describes the mail outcome after commit. Do not repeat the write to resend mail.

## Evidence before release

- Live vision_erp (PHP 8.2.7) and Backup erp-staging-dolibarr-1 (PHP 8.2.32) on srv1011043 matched local API SHA-256 f63f49d29da3661db1cfd258e4b2336ca30f1b0fcd34395ab85e194d9dc2789c. Verified router, model, email, shipment library and card hashes. Both modules enabled and manual_ref, date_atd and customer_visible present. Backup Swagger returned 500 before changes due to missing api/temp. No repair authorized there.
- PHP lint and deploy/tests/test_m157_logistics_rest.php passed on local PHP with synthetic SQLite and the native shipment and audit code. Lock order checked, SQLite does not model InnoDB contention. PHP 8.2 CGI with Dolibarr 24.0.1 Restler 3.1.0 and synthetic key authentication produced distinct POST, PUT and PATCH Swagger operations. All three accepted valid JSON, rejected missing keys and invalid statuses. No real mail.
- M011, M020 C01, M024 and four M056 shipment PHP suites passed. M020 C02 checks for old Customer Center documents page source strings and also fails on the unmodified integration base. No Customer Center files in this release.
- Production acceptance requires scoped backup, exact checksum, runtime lint and authenticated HTTPS Swagger before and after. On failure restore only the original API file if the installed checksum still matches this release.

## Live verified 2027-01-02 Asia/Shanghai

Codex deployed only `custom/chinaplanetlogistics/api/class/api_chinaplanetlogistics.class.php` from GitHub d08956b272fab5c3c6eefc62daf4af518bdd35a0 on codex/m157-logistics-rest. Source tree 734080ddcde29796e864bbe6405ef4891ea7b638. Installed SHA-256 1f5266f32674b415784fe44caf8968921104ecb4363d509def959d9a7053df44. No Backup changes, schema, role, n8n or customer record edits.

The existing internal Ops account has administrator rights. The endpoint itself needs only Logistics write or administrator permission. No key was printed or saved. Authenticated HTTPS Swagger on erp.visiontrading.biz changed from GET only to GET and POST for /chinaplanetlogisticsapi/shipments and GET, PUT and PATCH for /chinaplanetlogisticsapi/shipments/{id}. Independent verification passed with three distinct write operation IDs. The protected synthetic missing reference returned 404. Live POST rejected fk_soc=0, PUT and PATCH rejected status=99 with the expected field errors and HTTP 400 before persistence. Successful writes and email simulation were tested locally only.

Private original /root/m157-live-d08956b272fa/original.php and manifest on srv1011043. The guarded controller /root/m157-d08956b272fa.py has SHA-256 4e15e465f13f6609053a6ab17c6ea5402ce2a32be680c716cb390d7d00bf5801. For authorized recovery verify the controller digest and current installed SHA above, then invoke the controller with the rollback argument. It checks the original digest, restores only the API source and probes prior Swagger. No rollback was needed.
