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

## Office Expenses local result

On the Mac, disabled only the three activation settings for the custom office module, its staff entry and its workspace, plus the corresponding menu entry. The native expense report module remains on. The module remains in source control for recovery. Moved all 69 installed files out of the local web root, verified their hashes and the unchanged private receipt hashes, and compared counts on 23 protected tables. The settings rollback rehearsal succeeded. No staff assignments, receipts or business records were removed.

All four office endpoints and the bridge file returned HTTP 404 on loopback. After full load, the employee dashboard, Customer Center and My Day exposed no retired links at widths of 390 and 1440 pixels. Board statements still opened in English and Arabic. No physical phone or new customer login was used.

The private lab folder local-m148-office-20261214-164216-d821bf holds the archived module and before.json. Recovery requires verifying the hashes and checking for newer state, moving the directory back into the same local web root and restoring only those three flags and the office menu condition for the same entity in a transaction. Recheck access after recovery. Reapplying an old web tree alone does not restore the local configuration.

The staff customer overview and scoped customer view remain in place. The same board.php entry point also serves the external customer home. No change to customer portal routing is included.

## Staff customer navigation follow-up, 2026-12-15

Ahmed Hamed requested Boards as the single staff customer workspace. Codex will retire the staff Customer Center overview, route existing staff bookmarks through the existing access checks, and keep the external browser home and all data services. Verify role separation, scoped links, access to records without workspace activation and both languages on the isolated Mac only. The previous decision to retain the staff overview is superseded.

## Staff sidebar, 2026-12-16

Ahmed Hamed requested the Moaz navigation style in local ChinaPlanetOS. Codex will reuse the existing Boards, account and internal page navigation with one shared set of permission-aware links. Keep customer scope where the destination supports it. Check shipping, drawer use, RTL and English, and the direct invoice detail failure seen during the customer workflow. No new business rules, storage, permissions, customer publication or deployment to a server.

### Result on the isolated Mac

The former staff overview and the staff menu entry are retired. Both portal entry points still use the native identity checks. Staff bookmarks for a validated customer open Boards. Portal users retain the browser home. The two installed customer menu rows are external-only and the internal task entry is labelled Boards. Of 25 active customers, 19 have workspaces. Administrators can open the other six customers’ records without activating a workspace. No customer, board or accounting records were changed.

The shared staff sidebar belongs to Operations. Reuse workspace_navigation.lib.php and the matching CSS and JavaScript on the Boards, statement and internal records surfaces. The desktop menu uses a 256 px navy panel on the language's leading side, a single indigo current destination and 44 px controls. A per-user preference hides the panel on desktop. At 780 px and below use the dismissible drawer. Keep the native header, existing context actions and no-script navigation. The customer portal and print view are outside this layout. The website requests service is unconfigured here. Omit its link until the service is configured and the staff member has the corresponding permission.

The shipping orders screen now passes the validated customer to the return link. The invoice detail read no longer depends on a missing payment-note helper. It uses only the optional published note field and otherwise renders an empty note. Amounts and posting logic are unchanged.

Verification included 16 PHP suites, JavaScript syntax checks, a transactional menu rollback rehearsal and comparison of installed files. Loopback HTTP checks under the local staff test login covered 18 read-only destinations in each language including opening an unsaved shipment form. Signed-in desktop Chrome covered collapse, the customer to shipping orders round trip, the statement, invoice details and Arabic shipment navigation. Synthetic fixtures covered English and Arabic drawer open, Escape and horizontal fit at 390 px on Boards, statements and shipping. The external home had 37 fixture assertions and no live customer sign-in. No Backup ERP or production deployment.

Recovery copies in the private lab outside the web root are local-m148-boards-20261214-165557-942fb3, local-m148-menu-1hhr_9k9 and local-m148-menu-xdjzmxtn. Restore the latest changes first using the per-file manifests, removing only newly added files with matching digests. The first copy also has the three old menu entries. Restore just those menu fields after validating the current rows. Never roll back customer or financial tables for a presentation change.
