# M152 and M153 customer finance release

Ahmed Hamed approved local testing, Backup ERP and conditional Live rollout on 23 December 2026 China time. Codex is the operator. This release covers Customer Center invoice credits, customer-visible account activity and the net amount due. It does not change data, settings, staff rights or the status of any review.

## Behavior

Header credits settle invoices without increasing the gross amount. Line credits restore the invoiced amount once. Base currency lines use base amounts. An entity's CUST-CLEAR account represents clearing, so its allocation affects the balance and its memo never creates new cash. Mobile and email channels retain two directions. An unused credit reduces the displayed net amount without settling another invoice.

The customer dashboard shows five recent entries and links to the full statement. Board cash requires all existing publication switches, current approval and customer scope. When disabled, only the existing published invoice history feeds the dashboard. The staff report retains its own policy. Customer, entity and currency boundaries stay in place.

## Checks and release boundary

The scoped invoice and statement tests, including isolated customer and staff routes, run in deploy/tests. The combined publication test replaces the earlier Board-only expectation. With publication off it asserts that Board amounts and private identifiers stay out of the result. The clearing test checks both states against the same synthetic ledger.

The hosted payload contains only the eleven listed Customer Center source, CSS and translation files in the release manifest. A preflight checks the target identity, preimages, dependencies and read-only settings. Each target keeps separate owned originals and a marker for the new file. Restore only if the installed bytes still match this release. Preserve all financial activity. Deployment evidence is recorded separately.
