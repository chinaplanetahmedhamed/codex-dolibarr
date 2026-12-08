# M144 — Customer home and project statements

Owner: Ahmed Hamed. Executor: Codex. 2026-12-08 Asia/Shanghai.
Status: backup-ERP source deployed and verified on 2026-12-08; authenticated external-customer acceptance pending sign-in. Live release authorized by Ahmed ("ok push it") and held until that acceptance. No customer cash activation.

## Request and diagnosis

Repair project-statement navigation and redesign the customer home around account statements, shipment status, project links and published documents. Authenticated live customer inspection reproduced a project link opening an empty generic statement. Read-only production inspection confirmed the staff cash feature enabled, customer cash activation absent, and no reviewed cash entries for the sampled project. Customer identities and transaction evidence remain outside Git.

## Design and implementation plan

Keep the current native PHP/Dolibarr bootstrap, navy/teal/gold portal identity and navigation. Replace the external home content with a compact welcome/action row, account summary by original currency, shipment status/ETA/free-time rows, project statement shortcuts and secondary document/order/invoice/report links. Reduce empty banners and duplicated cards. Customer Center owns presentation; Logistics owns shipment facts; Operations owns reviewed cash.

Use the existing reviewed-cash service when its three current feature gates allow customer publication. Otherwise show the existing approved invoice-credit history with an explicit publication notice; never combine the independent ledgers, publish unreviewed entries, show a misleading zero for unpublished cash or change feature flags. Project filters must verify native customer/entity ownership and persist in links. Fail closed for unknown or foreign projects. Preserve invoice-credit compatibility and staff routes.

Alternatives considered: cosmetic-only changes leave the empty statement defect; copying the staff ledger exposes unreviewed cash/private data. The selected implementation reconnects the existing approved projections and makes unavailable/unpublished states explicit. These are engineering choices within Ahmed's requested design, not additional approved financial rules.

## Verification plan

Synthetic scoped SQL/renderer tests: other customers/entities/hidden shipments, unpublished versus empty versus failed finance, feature-gate matrix, project URL/scoping, original currency separation, escaping and read-only behavior. Exercise the rendered external home and project statement on English/Arabic desktop/phone fixtures. PHP lint and scoped existing finance tests. Commit/push scoped code per Ahmed's GitHub rule. No real customer fixtures, source publication or local preview establishes production deployment.

## Result and acceptance — 2026-12-08

External home now prioritizes the statement and native shipment status, ETA, recorded arrival and free-time end. Active projects have separate Board/statement links. Secondary documents, invoices, orders, quotations and reports retain existing routes. The staff dashboard is unchanged.

The legacy statement validates the requested native project/customer/entity, filters movements, invoices and summary by that project, preserves project/language in currency links and omits consolidated funding shortcuts in a project view. It no longer shows a numeric zero when no published balance exists. Customer cash feature flags and finance approvals are unchanged.

Local evidence: 31 synthetic SQL/renderer checks, 10 HTTP scenarios, M029 native-customer-funds regression and existing multi-currency tests passed. PHP syntax and diff checks passed. The design detector reported no findings. Independent read-only review found and then verified fixes for cross-project unpaid invoices, legacy SQL failure appearing empty/partial, and a consolidated invoice shortcut in project context. M031's older source-contract test fails on an unchanged documents.php predicate; the same missing predicate was verified in the baseline. This is not reported as a new pass or silently fixed.

Browser fixture checks covered Arabic 390px RTL and desktop, English reviewed-cash/empty/failure states and mobile menu. Arabic project navigation retained its language and project identity; viewport bounds showed 390px content within390px. Financial examples, dates and customer names are synthetic. This is presentation/service acceptance, not signed-in native ERP or MariaDB acceptance. A fresh hosted staff/customer check on backup-ERP and explicit release approval remain necessary before deployment. No production financial rows, settings, documents, schema or services changed.

The canonical shared DESIGN.md was absent at inspection. This scoped page reuses the incumbent portal palette/components; no global redesign contract or skill update was introduced. See the scoped [design notes](../design/M144_CUSTOMER_HOME.md).


## Authorized release checkpoint — 2026-12-08 Asia/Shanghai

Ahmed's "ok push it" authorizes this bounded release to backup-ERP and live, including recovery; no additional release approval is requested. Immutable application source is `ed9df69c97092906a226934a7002eba66a17e251`, seven files only. Archive SHA-256: `72530f95817c85b6eb6793fed4e0900a1d009b2a6f0dcee34aabb8324888a6e7`. Release/controller code is published on `codex/customer-home-statements`.

Backup-ERP applied at 21:27 Asia/Shanghai. Preflight checked the exact container/image, canonical custom volume, localhost18088 isolation, seven baseline hashes and unchanged cash-projection dependency. Four changed PHP files passed native lint; 31 service checks and10 HTTP fixture scenarios passed within native PHP8.2.32. All seven deployed hashes, TLS-served CSS and anonymous authentication were verified twice; Mac-side CSS hash also matched. Native fixtures use in-memory SQLite and loopback only, not MariaDB/customer fixtures. Fresh authenticated staff GET rendered the normal staff dashboard. External-customer hosted desktop/mobile acceptance remains pending login, so production was not applied.

The first source apply recovered automatically after an HTTP fixture tried disabled PHP process spawning. All seven original source states were verified restored. Subsequent private tests exposed disabled URL wrappers and two missing diagnostic-overlay dependencies; neither test changed application source. The revised controller starts a20-second private loopback PHP server using existing host Docker execution and uses socket HTTP. It preserves native PHP hardening. No database, publication setting, module, service or permission changed. Six local recovery cases covered before/after journal intent, new files, later human drift and corrupt backups; independent review accepted the recovery correction.

Recovery stays private at `/root/m144-release-20261208-r3/backup`; rollback verifies current hashes and prevalidates every backup before restoring only seven source paths. The failed attempt and diagnostics remain separately preserved. Never restore a database. Receipt: [sanitized backup evidence](../evidence/m144-backup-20261208.json). Actual procedure and remaining cases: [workflow acceptance](M144_WORKFLOW_ACCEPTANCE.md).
