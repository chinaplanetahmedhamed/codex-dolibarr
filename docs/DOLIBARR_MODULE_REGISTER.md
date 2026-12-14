# Dolibarr module ownership additions

| Mission | Owner | Existing module | Responsibility | State |
| --- | --- | --- | --- | --- |
| [M147](MISSIONS/M147_FINANCE_CENTER.md) | Ahmed Hamed | custom/chinaplanetcustomercenter | Financial Center dashboard. Dolibarr owns bank lines, Customer Center owns financial summaries, Operations owns Boards and order statements, Office Expenses owns branch spending. | Backup ERP scope only |
| [M146](MISSIONS/M146_ORDER_BALANCE.md) | Ahmed Hamed | custom/chinaplanetoperations | Staff order balance in the existing customer and project statements, with payment trace, print and export. Dolibarr retains ownership of orders, invoices and bank payments. | Backup ERP only, 83cfe403 |

The current module inventory remains in [resources](../resources.md).
