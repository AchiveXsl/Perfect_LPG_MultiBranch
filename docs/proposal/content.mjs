// Proposal content: the single source for both the Word and the PDF version.
// Edit text here, then run: node docs/proposal/build.mjs
// h1 starts a numbered section on a new page; h2 headings are numbered automatically (4.1, 4.2 ...).

export const meta = {
  product: 'Perfect LPG',
  title: 'LPG Distribution & Retail Management System',
  subtitle: 'One system for gas sales, every physical cylinder, customers, cash and profit, for one shop or many branches.',
  docType: 'Business Proposal',
  date: 'December 2026',
  preparedBy: 'Achivex System Ltd',
  coverFacts: [['Prepared by', 'Achivex System Ltd'], ['Location', 'Lahore, Pakistan'], ['Date', 'December 2026']],
  contact: [
    ['Company', 'Achivex System Ltd'],
    ['Phone / WhatsApp', '0321 7440116  (international: +92 321 7440116)'],
    ['Location', 'Lahore, Pakistan'],
  ],
};

export const blocks = [
  // ------------------------------------------------------------------ 1
  { h1: 'Executive Summary' },
  { p: 'Perfect LPG is a complete business management system built only for the LPG trade: distributors, dealers, filling points and retail cylinder shops. It replaces registers, spreadsheets and general shop software with one system that understands how LPG is really sold. Gas is sold by the kilogram, cylinders go out on security deposit, customers return part-used cylinders, gas is decanted between cylinders, and every branch has its own stock and cash.' },
  { p: 'The system tracks **every physical cylinder and the actual gas inside it**. Stock, money and customer cylinders therefore always reconcile, and the owner can see sales, profit, stock, receivables and cash for each branch or the whole company at any moment.' },
  { cards: [
    { t: 'Built for LPG', d: 'Gas by KG, cylinder sales, security deposits, cylinder returns and refills of customer cylinders, all on one point-of-sale screen.' },
    { t: 'Every cylinder counted', d: 'Each cylinder has its own code, status (filled, part-filled, empty, with customer, in transit), actual gas weight and full history.' },
    { t: 'Real profit', d: 'Purchase cost is matched to every sale (FIFO, LIFO or Average), so the dashboard shows true gross profit, not just sales.' },
    { t: 'Many branches, one system', d: 'Head Office and branches in one database, with stock transfers, branch-wise reports and central or branch purchasing.' },
    { t: 'Nothing silently deleted', d: 'Posted entries are voided with a reason and fully reversed. Every action is recorded in the audit log.' },
    { t: 'English and Urdu', d: 'Every screen works in English and in Urdu (right-to-left), so owners and counter staff each use the language they prefer.' },
  ] },

  // ------------------------------------------------------------------ 2
  { h1: 'The Challenges We Solve' },
  { p: 'LPG businesses lose money in places that general accounting or shop software does not see. Perfect LPG was designed around these everyday problems.' },
  { table: { head: ['Common problem', 'How Perfect LPG solves it'], widths: [40, 60], rows: [
    ['Cylinders given to customers on deposit are forgotten or never returned', 'Customer custody register: every cylinder held by each customer, the deposit taken and the gas rate it was issued at, with a full return and refund workflow'],
    ['Gas is sold by the KG but stock is counted in cylinders, so gas stock never matches', 'Gas stock is calculated from the actual gas weight in each physical cylinder. A sale of 5 KG takes exactly 5 KG from real cylinders'],
    ['Gas is lost in decanting, leakage and residual gas, and nobody knows how much', 'Decanting, wastage and leakage are recorded per cylinder with a reason, valued at cost and shown in the wastage report'],
    ['Rates change often and the counter keeps charging old prices', 'Central rate lists (retail, wholesale and special customer rates) with a start date and time. The POS always picks the right price, and rate overrides can be blocked or require a reason'],
    ['Customer credit gets out of control', 'Previous balance is carried into every sale, payments clear old balances first, and credit limits are enforced per customer or per branch'],
    ['Counter cash does not match the sales', 'Cash sessions per counter with opening balance, every cash in/out, and closing. Sales, receipts, expenses and loans post to the session automatically'],
    ['Stock sent to another branch goes missing', 'Stock transfers keep each cylinder traceable while in transit; the receiving branch confirms what arrived'],
    ['Owner cannot see what is happening at each branch', 'Branch-wise and company-wide dashboard and reports, available from anywhere when hosted online'],
    ['Entries are changed or deleted after the fact', 'No hard deletion of posted entries. Voids need a reason and permission, reverse every effect, and are kept in the audit log'],
    ['Nobody knows the real profit', 'Purchase cost layers are matched to each sale. Profit can be drilled down from the dashboard to customer, to sale, to the purchase lot used'],
  ] } },

  // ------------------------------------------------------------------ 3
  { h1: 'Solution at a Glance' },
  { p: 'Perfect LPG is organised into clear modules. Each user sees only the modules their role allows.' },
  { table: { head: ['Module', 'Screens'], widths: [28, 72], rows: [
    ['Dashboard', 'Summary cards, charts, current stock, profit drill-down'],
    ['Sales & Receipts', 'POS (Gas Sale, Cylinder Sale, Security Deposit, Cylinder Return), Sale History, Customer Receipts'],
    ['Purchasing', 'Purchases, Supplier Payments, filling plants, purchase rate correction'],
    ['Inventory', 'Inventory, Physical Cylinders and cylinder history, Opening Inventory, Old Issued Cylinders, Fill / Empty Cylinders, Gas Decanting, Cylinder Types, Stock Adjustment & History, Stock Transfers, Inventory Controls, Gas Wastage'],
    ['Parties & Ledgers', 'Customers and their ledgers, special rates and custody; Suppliers and their ledgers'],
    ['Cash & Expenses', 'Counter Cash, Expenses, Loans'],
    ['Reporting & Audit', 'Sales & Daily Report, Daily Stock, Inventory Detail, Cylinder Custody & Deposits, Customer Balances by Branch, Audit Log'],
    ['Configuration', 'LPG Rates, Branches, Users / Roles, Shop Settings, System Date, Database Backup, Online Database Sync'],
  ] } },
  { cards: [
    { t: '4', d: 'POS transaction types: Gas Sale, Cylinder Sale, Security Deposit, Cylinder Return' },
    { t: '3', d: 'Cost methods for profit: FIFO, LIFO and Weighted Average' },
    { t: 'Unlimited', d: 'Branches, users, customers, cylinder types and cylinders' },
    { t: '2', d: 'Interface languages: English and Urdu (right-to-left)' },
  ], numbers: true },
  { img: '01-dashboard', caption: 'Owner dashboard: purchases, sales and profit, payables, receivables, gas in KG, cylinders and cash at a glance' },

  // ------------------------------------------------------------------ 4
  { h1: 'Dashboard & Sales' },
  { h2: 'Dashboard & Analytics' },
  { p: 'The owner sees the whole business on one screen, for any date range.' },
  { bullets: [
    'Summary cards: purchases, sales and gross profit, supplier payables, customer receivables, available gas (KG), filled, empty and issued cylinders, expenses and counter cash',
    'Every card opens the detail behind it: cylinder type, then the individual cylinders, customers or cash movements',
    'Charts view: sales by hour, day, week or month, sales by payment mode, top customers and top-selling cylinder types',
    'Profit drill-down: customers, then a customer\'s sales, then one sale with its price, cost and the purchase lots used',
  ] },
  { img: '01b-dashboard-charts', caption: 'Charts view: sales trend, payment modes, recent transactions, top customers and top-selling items' },

  { h2: 'Point of Sale: Gas Sale and Cylinder Sale' },
  { p: 'One fast screen handles every kind of LPG transaction. The branch chooses which transaction types are visible and which one opens by default.' },
  { table: { head: ['Transaction type', 'What it does'], widths: [28, 72], rows: [
    ['Gas Sale / Refill', 'Sell gas by KG, by amount or by number of cylinders. Gas is drawn automatically from filled cylinders of that type, or the cashier picks the exact cylinder. A customer\'s own cylinder can be refilled.'],
    ['Cylinder Sale', 'Sell filled cylinders (gas by actual weight plus the cylinder price) or empty cylinders.'],
    ['Security Deposit / Issue Cylinder', 'Issue company cylinders to a customer against a refundable deposit (see next page).'],
    ['Cylinder Return / Refund Deposit', 'Take custody cylinders back and refund the deposit (see next page).'],
  ] } },
  { bullets: [
    'Prices come automatically from the customer\'s price list (retail, wholesale or special customer rate)',
    'Rate changes at the counter can be blocked, allowed, or allowed only with a reason; every change is recorded',
    'Previous outstanding balance, discount, net receivable and payment shown live; one receipt can be split across payment methods (for example part cash, part online)',
    'Walk-in customers are cash only; named customers are checked against their credit limit',
    'Gas quantity cannot exceed the gas actually in stock, unless the shop\'s stock policy allows it',
  ] },
  { img: '02-pos-sales', caption: 'Gas Sale: two lines drawn from specific filled cylinders, with live totals and payment panel' },
  { img: '37-receipt', caption: '80 mm thermal receipt with Print, Save as PDF and WhatsApp sharing', width: 38 },

  { h2: 'Security Deposit and Cylinder Return' },
  { p: 'Company cylinders can be issued to a customer against a refundable security deposit and later returned. The cylinder stays company property and is tracked in the customer\'s custody the whole time.' },
  { bullets: [
    'Issue: pick the exact physical cylinders by type and condition (filled, part-filled or empty); only the gas is charged, the deposit is held as a refundable liability, never as revenue',
    'Gas and deposit can be paid together; the shop decides whether a payment goes to the deposit or the gas first',
    'Return: only cylinders held by that customer can be selected; leftover gas is valued at the rate it was issued at and the deposit is refunded',
    'Repeated issue and return cycles are supported, and custody cylinders can be refilled in a normal Gas Sale',
  ] },
  { img: '42-security-deposit', caption: 'Security Deposit / Issue Cylinder: two physical C45 cylinders issued to a customer with a Rs. 10,000 deposit' },

  { h2: 'Sale History' },
  { bullets: [
    'Search every invoice by date, number, customer, transaction type and status',
    'Cylinders column shows what left the shop on each invoice, for example C45 (2), C11_8 (1)',
    'Reprint receipts; export the list to CSV or PDF',
    'Void a sale with a reason (with permission): stock, cylinders, custody, deposit, cash, customer balance and cost are all reversed automatically. A void is refused while a later transaction depends on the same cylinder',
  ] },
  { img: '03-sale-history', caption: 'Sale History with filters, cylinder summary, CSV / PDF export, reprint and void' },

  { h2: 'Customer Receipts' },
  { bullets: [
    'Record payments against a customer\'s outstanding balance by cash, cheque or online',
    'Receive Date defaults to today; an earlier date needs a reason, which is printed on the receipt',
    'Printable receipt, receipt history, and void with a reason that also reverses the counter cash',
  ] },
  { img: '04-customer-receipts', caption: 'Customer Receipts' },

  // ------------------------------------------------------------------ 5
  { h1: 'Purchasing & Suppliers' },
  { h2: 'Purchases' },
  { bullets: [
    'Receive filled cylinders with their actual gas weight (never more than the cylinder capacity), or empty cylinders, from suppliers and filling plants',
    'Refill purchases take the shop\'s own empty cylinders and return them filled',
    'Pay now, pay part or buy on credit; the unpaid amount becomes supplier payable',
    'Purchase Date & Time defaults to now; an earlier date needs a reason',
    'Central purchasing (Head Office buys for all branches and each line is received at the branch chosen) or split purchasing (each branch buys and pays for itself)',
    'Edit Rates after posting, with a reason. If the stock is already sold, the system asks before restating the profit on those sales',
    'Void a purchase with a reason; its stock, payable, cash and cost lots are reversed',
  ] },
  { img: '05-purchases', caption: 'New Purchase: supplier and plant, stock received per line, settlement and supplier account summary' },

  { h2: 'Supplier Payments & Supplier Ledger' },
  { bullets: [
    'Pay suppliers by cash, cheque or online; cash payments come out of the counter cash session',
    'Supplier ledger with opening balance, purchases, payments and running balance, exportable to PDF',
    'Supplier payments can be voided with a reason',
  ] },
  { img: '41-supplier-payments', caption: 'Supplier Payments' },

  // ------------------------------------------------------------------ 6
  { h1: 'Inventory & Cylinder Control' },
  { p: 'Inventory is never typed in as a number. It is built from physical cylinders and an unchangeable history of stock movements, so every KG and every cylinder can be explained.' },

  { h2: 'Inventory Overview' },
  { bullets: [
    'Current gas (KG), total, filled, part-filled and empty cylinders for the branch',
    'Stock by cylinder type with capacity, current gas, total capacity and how full the stock is',
    'Opens to the physical cylinders of each type and the history of each type',
  ] },
  { img: '07-inventory', caption: 'Inventory: current gas, filled / part-filled / empty cylinders and stock by cylinder type' },

  { h2: 'Physical Cylinders & Cylinder History' },
  { bullets: [
    'Every cylinder has its own code (for example C45-000060), capacity, current gas, status and location',
    'Search by code and filter by status: filled, part-filled, empty, with customer, in transit',
    'Each cylinder has a complete lifecycle ledger: opening, purchase, sale, decanting, transfer, adjustment and void, with gas in, gas out and running gas',
  ] },
  { img: '39-cylinder-list', caption: 'Physical Cylinders of one type, with counts of full, part-filled and empty cylinders' },
  { img: '40-cylinder-history', caption: 'Cylinder history and running gas ledger of one physical cylinder' },

  { h2: 'Opening Inventory' },
  { bullets: [
    'Enter existing stock when the system starts: filled cylinders with their actual gas, part-filled and empty cylinders',
    'Import opening stock from an Excel template',
    'Optional cost per KG of gas and per cylinder, so profit is correct from the first sale',
  ] },
  { img: '08-opening-inventory', caption: 'Opening Inventory with Excel template and import' },

  { h2: 'Old Issued Cylinders' },
  { bullets: [
    'Record cylinders that customers were already holding before the system started, one row per issue: customer, cylinder type, quantity, rate, amount received and outstanding',
    'The cylinders appear in the customer\'s custody and the outstanding amount is added to the customer\'s balance; shop stock, sales and cash do not change',
    'They are returned later through the normal Cylinder Return; an entry can be voided with a reason until a cylinder is returned or used',
  ] },
  { img: '09-old-issued', caption: 'Old Issued Cylinders: one grid row per issue, saved together' },

  { h2: 'Fill / Empty Cylinders' },
  { bullets: [
    'Convert shop cylinders of one type between empty and full, for example after refilling at the shop',
    'Empty to Full fills each cylinder to its capacity; Full to Empty needs a reason and takes the cylinders with the most gas first',
    'Changes stock only, with full history; no purchase, sale, cost or cash is recorded',
  ] },
  { img: '10b-fill-filled', caption: 'Fill / Empty Cylinders: two empty C45 cylinders being converted to full' },

  { h2: 'Gas Decanting' },
  { bullets: [
    'Move gas from source cylinders into empty or part-filled target cylinders, for example from a 45 kg cylinder into domestic cylinders',
    'Choose by type and count, or tick exact cylinders; part-filled sources are used first and part-filled targets are topped up first',
    'Fill each target to full, or a set number of KG each',
    'Gas lost in the process is recorded (total or per cylinder) with a reason, valued at cost and shown in the wastage report; a loss above 3% gives a warning',
    'The Check panel shows exactly what each cylinder will give and receive before saving',
    'Any decanting can be voided with a reason and is fully reversed',
  ] },
  { img: '11b-decant-filled', caption: 'Gas Decanting: one C45 tops up a part-filled C6, with 0.1 KG lost; the Check panel shows before and after for each cylinder' },

  { h2: 'Stock Adjustment & History' },
  { bullets: [
    'Correct stock safely: gas (KG) on one physical cylinder, or a cylinder count by type',
    'Increase or decrease, with a reason from a list and optional notes',
    'Gas adjustments change the actual weight of the selected cylinder; a cylinder whose gas reaches zero becomes empty',
    'Every adjustment gets a reference number and a permanent history with before and after values; cylinders held by customers cannot be adjusted',
  ] },
  { img: '13b-adjust-filled', caption: 'Stock Adjustment: adding 0.5 KG to one C45 cylinder after a physical count' },

  { h2: 'Inventory Controls & Gas Wastage' },
  { bullets: [
    'Stock validation: ON blocks selling more gas or cylinders than are in stock; can be set for the shop and per cylinder type',
    'Permitted wastage as a percentage or a fixed KG, per shop and per cylinder type',
    'Record leakage or residual gas on a filled cylinder with a reason; recording all remaining gas makes the cylinder empty',
    'Wastage history by date and cylinder type',
  ] },
  { img: '16-inventory-controls', caption: 'Inventory Controls: stock validation, wastage allowance and wastage recording' },

  { h2: 'Cylinder Types' },
  { bullets: [
    'Define each cylinder type with code, name, capacity, tare weight, empty cylinder sale price and display order',
    'Several types may share one capacity (for example two brands of 11.8 kg)',
    'Types can be deactivated; a type can only be deleted when it has no stock and no transactions',
  ] },
  { img: '12-cylinder-types', caption: 'Cylinder Types' },

  // ------------------------------------------------------------------ 7
  { h1: 'Multi-Branch & Stock Transfers' },
  { h2: 'Branches' },
  { bullets: [
    'One Head Office and any number of branches; each branch has its own stock, POS, cash, rates and settings',
    'Users pick a branch at sign-in and can switch from the top bar; each user can have a different role in each branch',
    'Owners and administrators can be given access to every branch, including new ones',
    'Reports for one branch or the whole company',
  ] },
  { img: '32-branch-select', caption: 'Branch selection at sign-in' },
  { img: '27-branches', caption: 'Branches' },

  { h2: 'Stock Transfers' },
  { bullets: [
    'Dispatch filled and empty cylinders to another branch by type and count, or tick the exact filled cylinders (for example part-used ones)',
    'Record the vehicle, driver or reason in the notes; the transfer date can be set within the branch\'s back-date limit',
    'Cylinders leave the sending branch at once and show as in transit until the receiving branch confirms them, with the gas received per cylinder',
    'A transfer can be cancelled; the cylinders return to the sender with a full history',
    'Transfer list with outgoing and incoming transfers, status (in transit, received, cancelled) and date filter',
  ] },
  { img: '15b-transfer-filled', caption: 'New Stock Transfer: 5 filled and 2 empty cylinders to another branch' },
  { img: '14b-transfer-list', caption: 'Stock Transfers list with direction, quantities, gas and status' },
  { img: '14c-transfer-detail', caption: 'Transfer detail: dispatched, received, and each cylinder with gas sent and received' },

  // ------------------------------------------------------------------ 8
  { h1: 'Customers, Credit & Custody' },
  { h2: 'Customers' },
  { bullets: [
    'Customer master with price list (retail, wholesale or shop default), credit sale allowed or not, credit limit, opening balance and home branch',
    'Customers can be shared by all branches or belong to one branch, with credit checked per branch or company-wide',
    'Import customers from Excel',
    'Special rates per customer, with start date and history',
  ] },
  { img: '17-customers', caption: 'Customers / Parties with Excel import, ledgers and special rates' },

  { h2: 'Customer Ledger' },
  { bullets: [
    'One page per customer: opening balance, total purchased, current balance and security deposits held',
    'Tabs for sales, receipts, security deposits, cylinder custody, a timeline and details',
    'Export the ledger to PDF or share it on WhatsApp',
  ] },
  { img: '38-customer-ledger', caption: 'Customer Ledger: balances and account summary' },
  { img: '38b-customer-custody', caption: 'Customer Ledger, Cylinder Custody tab: the exact cylinders this customer holds' },

  { h2: 'Cylinder Custody & Deposits Report' },
  { bullets: [
    'All company cylinders currently held by customers, for one branch or the whole company',
    'Security deposits held, shown as a refundable liability',
    'Cylinder, type, gas, deposit and issue date for each customer',
  ] },
  { img: '33-custody', caption: 'Customer Cylinder Custody & Security Deposits' },

  // ------------------------------------------------------------------ 9
  { h1: 'LPG Rates & Pricing' },
  { bullets: [
    'Retail and wholesale price lists: gas per KG, gas per full cylinder and empty cylinder price, per cylinder type',
    'Per KG and per cylinder prices convert into each other automatically when only one is set',
    'Special customer rates take priority for that customer; walk-in customers use the walk-in price list',
    'Every new price has an Effective From date and time, so tomorrow\'s price can be scheduled today',
    'Prices are never overwritten: Stop ends a price, Cancel removes a scheduled one, the old price stays in History, and posted sales keep the price they were sold at',
    'Every change is logged with user, time and reason',
  ] },
  { img: '26-lpg-rates', caption: 'LPG Rates: retail grid with scheduled start, Stop and full history' },

  // ------------------------------------------------------------------ 10
  { h1: 'Cash, Expenses & Loans' },
  { h2: 'Counter Cash' },
  { bullets: [
    'Open a cash session with a float; every cash sale, receipt, supplier payment, expense and loan entry posts to it automatically',
    'Move cash in or out with a note, and close the session with a count',
    'Choose one session per day, or sessions that stay open until a user closes them; full session history',
  ] },
  { img: '19-counter-cash', caption: 'Counter Cash session' },

  { h2: 'Expenses' },
  { bullets: [
    'Record expenses by category and payment method',
    'Date filter (current month by default), totals and PDF export',
  ] },
  { img: '20-expenses', caption: 'Expenses' },

  { h2: 'Loans' },
  { bullets: [
    'Record money the business borrows from lenders who are not customers or suppliers',
    'Loan Received and Repayment entries by cash, cheque or online; cash entries move the counter cash',
    'Each lender\'s balance and ledger; a repayment cannot exceed what is owed',
    'Loans are kept as a liability, never as sales, profit or expense; entries are voided with a reason, never deleted',
  ] },
  { img: '21-loans', caption: 'Loans: received and repayment entries, lenders and history' },

  // ------------------------------------------------------------------ 11
  { h1: 'Profit, Reports & Audit' },
  { h2: 'Profit & Cost Control' },
  { bullets: [
    'Each purchase and opening stock entry creates cost lots for gas (per KG) and cylinders',
    'Every sale consumes cost lots by the branch\'s chosen method: FIFO, LIFO or Weighted Average',
    'Gross profit per sale, per customer and per period, with drill-down to the purchase lot used',
    'Gas lost in decanting or wastage is charged at cost, so profit is never overstated',
    'Changing the cost method never changes sales already posted',
  ] },

  { h2: 'Reports' },
  { table: { head: ['Report', 'What it shows'], widths: [32, 68], rows: [
    ['Sales & Daily Report', 'Sales, purchases, payment modes and security deposits for any period and branch'],
    ['Daily Stock', 'Stock by cylinder type as at the end of the branch\'s working date'],
    ['Inventory Detail', 'Gas stock, filled and empty counts, stock by cylinder type and part-used cylinders'],
    ['Cylinder Custody & Deposits', 'Cylinders held by customers and deposits held'],
    ['Customer Balances by Branch', 'Receivables per customer for one branch or the whole company'],
    ['Customer and Supplier Ledgers', 'Full statements with opening balance, exportable to PDF'],
  ] } },
  { img: '22-reports', caption: 'Sales & Daily Reports with branch scope and links to the other reports' },
  { img: '23-inventory-detail', caption: 'Inventory Detail Report' },
  { img: '24-customer-balances', caption: 'Customer Balances by Branch' },

  { h2: 'Audit Log' },
  { bullets: [
    'Every create, change, void and setting change is recorded with user, date, branch and the values saved',
    'Searchable and sortable, for owners and auditors',
  ] },
  { img: '25-audit-log', caption: 'Audit Log' },

  // ------------------------------------------------------------------ 12
  { h1: 'Administration & Security' },
  { h2: 'Users, Roles & Permissions' },
  { bullets: [
    'Users with a role per branch: Administrator, Manager, Cashier or your own roles',
    'Editable permissions for each role; menus hide everything a user is not allowed to use',
    'Sensitive actions (voids, rate changes, back-dating, System Date) need their own permission and a reason',
  ] },
  { img: '28-users-roles', caption: 'Users and role permissions' },

  { h2: 'Shop Settings' },
  { p: 'Each branch has its own settings, grouped into tabs: General, Appearance, POS & Sales, Pricing, Inventory Control, Cash & Payments, Cylinder Custody, Security & Void, Receipt & Printing, and Backup & Maintenance.' },
  { img: '29-shop-settings', caption: 'Shop Settings: POS & Sales tab' },

  { h2: 'System Date' },
  { bullets: [
    'Each branch has a working date, chosen from the top bar by authorised users, so missed days can be entered on the right date',
    'The top bar turns amber when the branch is working on a past or future date',
    'Every entry still keeps the real time it was typed, and the system refuses entries that would contradict later transactions on the same cylinders',
  ] },

  { h2: 'Backup & Online Sync' },
  { bullets: [
    'Database backups on demand, with download and email; an automatic safety backup is taken before every restore',
    'Online Database Sync: a shop running locally copies its data to an online database every hour over an encrypted connection, so the owner can check the business from anywhere',
  ] },
  { img: '31-online-sync', caption: 'Online Database Sync' },

  { h2: 'English and Urdu Interface' },
  { p: 'Every screen, menu and message is available in English and Urdu. Urdu uses a full right-to-left layout. Each user can switch language with one click from the top bar.' },
  { img: '35-dashboard-urdu', caption: 'The dashboard in Urdu with right-to-left layout' },

  // ------------------------------------------------------------------ 13
  { h1: 'Deployment & Technology' },
  { h2: 'Deployment options' },
  { p: 'Choose the setup that fits your internet, number of branches and IT preference. The software is the same in every option.' },
  { table: { head: ['Option', 'Best for', 'How it works'], widths: [18, 30, 52], rows: [
    ['Cloud', 'Several branches; owners who travel', 'Hosted online. Every branch and the owner sign in from a browser on PC, laptop, tablet or phone.'],
    ['On-premise', 'Single shop; weak or costly internet', 'One-click Windows installer sets up the web server and database on the shop PC as Windows services. Works fully offline.'],
    ['Hybrid', 'Shops that want offline speed and remote visibility', 'Runs locally at the shop and copies data to an online database every hour for the owner\'s remote view.'],
  ] } },
  { h2: 'Technology & data safety' },
  { table: { head: ['Area', 'Details'], widths: [25, 75], rows: [
    ['Platform', 'Web application on PHP 8 and MySQL 8. Runs in any modern browser; no software to install on user PCs.'],
    ['Data integrity', 'Every financial posting runs as one database transaction, so a power cut or network drop never leaves half an entry. Stock is derived from physical cylinders and movement history, never typed in.'],
    ['Audit trail', 'Posted entries are voided, not deleted. Each void needs a reason and is recorded with user, time and branch.'],
    ['Backup', 'Backups on demand, an automatic safety backup before every restore, and download or email of backup files.'],
    ['Upgrades', 'Versioned database upgrades keep your data intact when new features are released.'],
    ['Licensing', 'On-premise installations are licensed to the client machine.'],
    ['Support tools', 'Optional diagnostics log that the support team can use to resolve issues quickly, with passwords and secrets masked.'],
  ] } },

  // ------------------------------------------------------------------ 14
  { h1: 'Implementation Plan' },
  { p: 'A typical single-branch implementation takes about two weeks; each extra branch usually adds two to three days. Timelines are agreed with you before work starts.' },
  { steps: [
    { t: 'Discovery', w: 'Days 1–2', d: 'Understand your branches, cylinder types, price lists, customers, credit practice and the reports you need.' },
    { t: 'Setup & configuration', w: 'Days 3–5', d: 'Install (cloud, on-premise or hybrid), configure branches, users, roles, cylinder types, rates and shop settings.' },
    { t: 'Data migration', w: 'Days 5–8', d: 'Import customers, suppliers, opening stock, opening balances and cylinders already with customers.' },
    { t: 'Training', w: 'Days 8–10', d: 'Hands-on training for owners, managers and counter staff, in English or Urdu.' },
    { t: 'Go-live & support', w: 'Day 10 onward', d: 'Parallel run, go-live, and close support during the first weeks of use.' },
  ] },

  // ------------------------------------------------------------------ 15
  { h1: 'Packages & Support' },
  { p: 'Every package includes all modules described in this proposal. Pricing is quoted for each client in Pakistani Rupees (PKR) or US Dollars (USD), based on the number of branches, users and the deployment option chosen.' },
  { table: { head: ['Package', 'Best for', 'Includes'], widths: [20, 30, 50], rows: [
    ['Single Branch', 'One shop or depot', 'All modules for one location, installation, data migration and staff training'],
    ['Multi-Branch', 'Head Office with branches', 'Everything in Single Branch, plus branches, stock transfers, central or branch purchasing and company-wide reports'],
    ['Enterprise', 'Large distributors', 'Unlimited branches, cloud or hybrid hosting, priority support and custom reports'],
  ] } },
  { h2: 'Support & Maintenance' },
  { bullets: [
    'Help by phone, WhatsApp and remote session',
    'Bug fixes and regular feature updates during the support period',
    'Data health checks and help with backups',
    'Additional training for new staff on request',
  ] },

  // ------------------------------------------------------------------ 16
  { h1: 'Why Perfect LPG' },
  { cards: [
    { t: 'Designed for the LPG trade', d: 'Not a general POS adapted for gas. Cylinders, KG, deposits, custody, decanting and transfers are part of the core.' },
    { t: 'Controls that stop leakage', d: 'Every cylinder, KG, rupee and rate change is traceable to a user, a reason and a time.' },
    { t: 'Grows with you', d: 'Start with one shop and add branches, users and cylinder types without changing systems.' },
    { t: 'Works your way', d: 'Cloud, on-premise or hybrid; English or Urdu; central or branch purchasing; FIFO, LIFO or Average cost.' },
  ] },
  { callout: { t: 'Next step: a live demo on your own data', d: 'We will set up a demo with your cylinder types, rates and a few of your customers, so your team can try the system before deciding.' } },
  { contact: true },
];
