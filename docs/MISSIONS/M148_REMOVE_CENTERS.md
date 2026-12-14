# M148 — Retire two Customer Center screens locally

Ahmed Hamed owns this decision. Codex is the implementer. 2026-12-15 Asia/Shanghai.
The Mac runtime on 127.0.0.1:18121 matches 912bb6c1 with the established Mac Office binding. Work on codex/m148-remove-centers keeps the separate Backup experiments out of this checkout.

Remove only the staff portfolio and project operations pages from China Planet Customer Center. Remove their shortcuts, retire their two installed local menu entries and check the former URLs with and without context. Keep existing financial services, evidence, rights, customer statements, Boards, team tasks, internal workflow records and shipping. Do not deploy to Backup ERP or production.

## Local result for the two pages

The Customer Center descriptor no longer registers either page. The two corresponding local menu rows were disabled in a transaction after a rollback rehearsal. The staff dashboard and Customer Center retain their currency summaries without links to the removed portfolio. The account shortcut in Boards already targeted the scoped customer statement and is labelled accordingly. The independent Operations module keeps its register, procedures and task pages under Team overview. The standalone adjustment and managed fund tools remain separate.

Both old paths returned HTTP 404 with and without customer and project parameters. Ten navigation and workflow suites and 37 synthetic customer home checks passed. The local staff session showed no links to the two pages in Arabic or English. Tested a 1440px desktop and 390px phone layout, including expanding Work and reaching Boards. The Arabic account shortcut opened the scoped balance page. The shared navigation test now covers the logistics write permission used by the local baseline. No new financial posting or customer publication was tested.

Local recovery is in the private lab folder named local-m148-20261214-163745-969e45 outside the document root. To undo, check for subsequent file and menu changes, restore the 15 original files verified against files.json and restore just the two enabled expressions from menus.json for the matching entity, module and routes.

## Additional local scope

Ahmed asked to remove Office Expenses as well. Retire the custom office application on the Mac only. Preserve the upstream module source, native Expense Reports, assignments, evidence, reports, data and customer workflows. Check local activation flags, remove access to all custom office entry points, and verify the remaining workspace.
