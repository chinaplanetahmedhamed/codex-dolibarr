# M155 • One shipping rate sheet for seven loading ports

Ahmed Hamed owns business approval. Codex owns implementation and local QA on codex/m155-multi-port-rates from 6d106245d534546de09090a0caa22b85e9da6f27. Scope covers the existing shipping prices module and its draft review. No database migration, global settings change, deployment or publication.

Use one UTF-8 CSV, a single effective date as ISO text and a single source. The header must be exactly

```
POL,Shipping Line,POD,Route,20GP USD,40GP USD,40HQ USD,Cut-off,ETD,Vessel / Voyage,Region,Source row,Internal notes,Effective date
```

Use origin city names Guangzhou, Shenzhen, Shanghai, Qingdao, Tianjin, Ningbo or Lianyungang. Put supplier USD amounts in the price fields. Leave missing prices empty. Exclude unissued prices. Each cell is filtered before configured margins. Cut-off and ETD are independent staff fields. Use TBC for an unconfirmed cut-off. Internal review stores the schedule in the import report, restricted to staff with note review access. Legacy imports retain their existing behavior.

Run the CLI test with DOL_DOCUMENT_ROOT pointing to a compatible Dolibarr htdocs tree. Local PHP coverage includes all seven ports, carrier codes, missing/invalid values, USD-only checking, threshold boundary, margin and legacy compatibility. Runtime database persistence, access and release checks are separate gates. Verify a synthetic draft on Backup first, including the staff-only preview, and compare current release hashes before deployment. Roll back only the module files from a scoped snapshot, preserving business records. Do not publish test or supplier rates as part of code deployment.
