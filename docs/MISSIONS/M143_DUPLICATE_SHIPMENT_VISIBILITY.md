# M143 — Duplicate shipment visibility correction

Owner: Ahmed Hamed. Executor: Codex. Date: 2026-12-02 Asia/Shanghai.

Status: production data correction completed; fresh customer-browser acceptance pending (session expired).

Ahmed authorized hiding the older confirmed duplicate shipment from the live customer portal while retaining the newer shipment and its published documents. This is a bounded operational data correction, separate from M121. It changes no business rules or application code.

Plan: verify the production host/container and existing visibility behavior; capture a private scoped recovery copy; lock and compare both records and related document/history rows; change only the older record customer_visible flag; verify persisted visibility, the remaining visible shipment, unchanged documents and preserved history. Abort before commit on unexpected differences. Recovery restores the one flag under a comparison guard, never a database restore.

Production target: erp.visiontrading.biz, vision_erp. No staging copy of customer data, code deployment, schema change, restart, deletion, finance/status change or credential change is part of this correction. Customer identifiers and recovery data remain outside Git in private operational evidence.

Acceptance: one customer-visible active shipment for the affected customer; the older record remains internally available; all 14 current shared documents and their published links remain attached to the retained record. Database readback and customer-browser acceptance are reported separately.

## Verified outcome

Applied on 2026-12-02 at 19:27 Asia/Shanghai (11:27 UTC). The exact production container identity and custom-volume mount were verified. A root-private recovery copy was durably written before mutation. Transactional identity/concurrency checks and full row/document/history/version comparisons passed; only the older record visibility flag and its database-managed timestamp could differ. A separate read-only transaction confirmed one visible active shipment, 14 current shared documents, 14 public document links and all four historical events preserved. No code, finance, status, document, schema or service was changed. No customer data was copied to staging or Git.

The existing external-customer source predicates exclude hidden shipments from count/list and deny their direct detail route. The incognito customer window was found, but refresh returned the login screen. Therefore fresh authenticated positive/negative browser acceptance remains pending; the completed database correction is not described as browser-accepted. Private recovery snapshots and receipt remain on the production host, outside the web root, under root-only access; a private local result records their location. Recovery was prepared and not invoked.
