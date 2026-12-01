// Proposal content: the single source for both the Word and the PDF version.
// Edit text here, then run: node docs/proposal/build.mjs
// Text in [square brackets] is a placeholder to fill in before sending.

export const meta = {
  product: 'Perfect LPG',
  title: 'LPG Distribution & Retail Management System',
  subtitle: 'One system for gas sales, every physical cylinder, customers, cash and profit, for one shop or many branches.',
  docType: 'Business Proposal',
  date: 'December 2026',
  preparedFor: '[Client Name / Company]',
  preparedBy: '[Your Company Name]',
  contact: { phone: '[+92 3XX XXXXXXX]', email: '[sales@yourcompany.com]', web: '[www.yourcompany.com]', address: '[Office address, City, Country]' },
};

// Block types: h1 (numbered section, starts a new page), h2, p, bullets, table, cards, img, callout, steps, quote
export const blocks = [
  { h1: 'Executive Summary' },
  { p: 'Perfect LPG is a complete business management system built only for the LPG trade: distributors, dealers, filling points and retail cylinder shops. It replaces registers, spreadsheets and general shop software with one system that understands how LPG is really sold. Gas is sold by the kilogram, cylinders go out on security deposit, customers return part-used cylinders, and every branch has its own stock and cash.' },
  { p: 'The system tracks **every physical cylinder and the actual gas inside it**. Stock, money and customer cylinders therefore always reconcile, and the owner can see sales, profit, stock, receivables and cash for each branch or the whole company at any moment.' },
  { cards: [
    { t: 'Built for LPG', d: 'Gas by KG, cylinder sales, security deposits, cylinder returns and refills of customer cylinders, all on one point-of-sale screen.' },
    { t: 'Every cylinder counted', d: 'Each cylinder has its own code, status (filled, part-filled, empty, with customer, in transit) and actual gas weight.' },
    { t: 'Real profit', d: 'Purchase cost is matched to every sale (FIFO, LIFO or Average), so the dashboard shows true gross profit, not just sales.' },
    { t: 'Many branches, one system', d: 'Head Office and branches in one database, with stock transfers, branch-wise reports and central or branch purchasing.' },
    { t: 'Nothing silently deleted', d: 'Posted entries are voided with a reason and fully reversed. Every action is recorded in the audit log.' },
    { t: 'English and Urdu', d: 'Every screen works in English and in Urdu (right-to-left), so owners and counter staff each use the language they prefer.' },
  ] },

  { h1: 'The Challenges We Solve' },
  { p: 'LPG businesses lose money in places that general accounting or shop software does not see. Perfect LPG was designed around these everyday problems.' },
  { table: { head: ['Common problem', 'How Perfect LPG solves it'], widths: [40, 60], rows: [
    ['Cylinders given to customers on deposit are forgotten or never returned', 'Customer custody register: every cylinder held by each customer, the deposit taken and the gas rate it was issued at, with a full return and refund workflow'],
    ['Gas is sold by the KG but stock is counted in cylinders, so gas stock never matches', 'Gas stock is calculated from the actual gas weight in each physical cylinder. A sale of 5 KG takes exactly 5 KG from real cylinders'],
    ['Rates change often and the counter keeps charging old prices', 'Central rate lists (retail, wholesale and special customer rates) with a start date and time. The POS always picks the right price, and rate overrides can be blocked or require a reason'],
    ['Customer credit gets out of control', 'Previous balance is carried into every sale, payments clear old balances first, and credit limits are enforced per customer or per branch'],
    ['Counter cash does not match the sales', 'Cash sessions per counter with opening balance, every cash in/out, and closing. Sales, receipts, expenses and loans post to the session automatically'],
    ['Owner cannot see what is happening at each branch', 'Branch-wise and company-wide dashboard and reports, available from anywhere when hosted online'],
    ['Entries are changed or deleted after the fact', 'No hard deletion of posted entries. Voids need a reason and permission, reverse every effect, and are kept in the audit log'],
    ['Nobody knows the real profit', 'Purchase cost layers are matched to each sale. Profit can be drilled down from the dashboard to customer, to sale, to the purchase lot used'],
  ] } },

  { h1: 'Solution at a Glance' },
  { p: 'Perfect LPG is organised into clear modules. Each user sees only the modules their role allows.' },
  { table: { head: ['Module', 'What it covers'], widths: [30, 70], rows: [
    ['Dashboard & Analytics', 'Live summary cards, charts, current stock and profit drill-down'],
    ['Sales & Receipts', 'POS (4 transaction types), sale history, printable / PDF / WhatsApp receipts, customer receipts'],
    ['Purchasing', 'Purchases from suppliers and filling plants, supplier payments, rate correction'],
    ['Inventory', 'Physical cylinders, opening stock, old issued cylinders, fill / empty, gas decanting, adjustments, wastage, stock transfers'],
    ['Parties & Ledgers', 'Customers and suppliers, credit limits, ledgers, special rates, Excel import'],
    ['Cash & Expenses', 'Counter cash sessions, expenses, loans from lenders'],
    ['Reporting & Audit', 'Sales, stock, custody, balances by branch, ledgers, audit log, CSV / PDF export'],
    ['Configuration', 'LPG rates, cylinder types, branches, users and roles, shop settings, backup, online sync'],
  ] } },
  { cards: [
    { t: '4', d: 'POS transaction types: Gas Sale, Cylinder Sale, Security Deposit, Cylinder Return' },
    { t: '3', d: 'Cost methods for profit: FIFO, LIFO and Weighted Average' },
    { t: 'Unlimited', d: 'Branches, users, customers, cylinder types and cylinders' },
    { t: '2', d: 'Interface languages: English and Urdu (right-to-left)' },
  ], numbers: true },
  { img: '01-dashboard', caption: 'Owner dashboard: purchases, sales and profit, payables, receivables, gas in KG, cylinders and cash at a glance' },

  { h1: 'Features by Module' },
  { p: 'This section walks through each module with screens taken from the live system.' },

  { h2: '4.1  Dashboard & Analytics' },
  { p: 'The owner sees the whole business on one screen, for any date range.' },
  { bullets: [
    'Summary cards: purchases, sales and gross profit, supplier payables, customer receivables, available gas (KG), filled, empty and issued cylinders, expenses and counter cash',
    'Every card opens the detail behind it: cylinder type, then the individual cylinders, customers or cash movements',
    'Charts view: sales by hour, day, week or month, sales by payment mode, top customers and top-selling cylinder types',
    'Profit drill-down: customers, then a customer\'s sales, then one sale with its price, cost and the purchase lots used',
    'Current Stock tab, and a "System Date" view that shows the business as it stood at the end of any day',
  ] },
  { img: '01b-dashboard-charts', caption: 'Charts view: sales trend, payment modes, recent transactions, top customers and top-selling items' },

  { h2: '4.2  Point of Sale (POS)' },
  { p: 'One fast screen handles every kind of LPG transaction. The branch chooses which types are visible and which one opens by default.' },
  { table: { head: ['Transaction type', 'What it does'], widths: [28, 72], rows: [
    ['Gas Sale / Refill', 'Sell gas by KG, by amount or by number of cylinders. Gas is drawn automatically from filled cylinders of that type, or the cashier picks the exact cylinder. A customer\'s own cylinder can be refilled.'],
    ['Cylinder Sale', 'Sell filled cylinders (gas by actual weight plus the cylinder price) or empty cylinders.'],
    ['Security Deposit / Issue Cylinder', 'Issue company cylinders to a customer against a refundable deposit. Only the gas is charged; the cylinder remains company property in the customer\'s custody.'],
    ['Cylinder Return / Refund Deposit', 'Take custody cylinders back, refund the deposit and value any leftover gas at the rate it was issued at.'],
  ] } },
  { bullets: [
    'Prices come automatically from the price list of the customer (retail, wholesale or special customer rate)',
    'Rate changes at the counter can be blocked, allowed, or allowed only with a reason, and every change is recorded',
    'Previous outstanding balance, discount, net receivable and payment shown live; one receipt can be split across payment methods (for example part cash, part online)',
    'Walk-in customers are cash only; named customers are checked against their credit limit',
    '80 mm thermal receipt with print, save as PDF and share on WhatsApp',
  ] },
  { img: '02-pos-sales', caption: 'POS Sales: two gas lines drawn from specific filled cylinders, with live totals and payment panel' },
  { img: '37-receipt', caption: '80 mm sale receipt with Print, Save as PDF and WhatsApp sharing', width: 40 },

  { h2: '4.3  Sale History & Customer Receipts' },
  { bullets: [
    'Search every invoice by date, number, customer, transaction type and status',
    'Cylinders column shows what left the shop on each invoice (for example C45 (2), C11_8 (1))',
    'Reprint receipts; export the list to CSV or PDF',
    'Void a sale with a reason: stock, cylinders, custody, deposit, cash, customer balance and cost are all reversed automatically',
    'Customer Receipts: record payments against outstanding balances by cash, cheque or online, with back-dating (reason required) and printable receipts',
  ] },
  { img: '03-sale-history', caption: 'Sale History with filters, cylinder summary, CSV / PDF export, reprint and void' },

  { h2: '4.4  Purchasing & Suppliers' },
  { bullets: [
    'Receive filled cylinders with their actual gas weight, or empty cylinders, from suppliers and filling plants',
    'Refill purchases take the shop\'s own empty cylinders and return them filled',
    'Pay now, pay part or buy on credit; the unpaid amount becomes supplier payable',
    'Central purchasing (Head Office buys for all branches and delivers to each) or split purchasing (each branch buys and pays for itself)',
    'Edit Rates after posting with a reason; if the stock is already sold the system restates the profit on those sales',
    'Supplier payments by cash, cheque or online, with supplier ledger and running balance',
  ] },
  { img: '05-purchases', caption: 'New Purchase: supplier and plant, stock received per line, settlement and supplier account summary' },

  { h2: '4.5  Inventory & Cylinder Tracking' },
  { p: 'Inventory is never typed in as a number. It is built from physical cylinders and an unchangeable history of stock movements, so it is always explainable.' },
  { table: { head: ['Screen', 'Purpose'], widths: [30, 70], rows: [
    ['Inventory', 'Stock by cylinder type (filled, part-filled, empty) down to each physical cylinder, its gas weight and its full history'],
    ['Opening Inventory', 'Enter existing stock or import it from Excel, with cost per KG and per cylinder'],
    ['Old Issued Cylinders', 'Record cylinders customers already held before the system started, so they can be returned normally'],
    ['Fill / Empty Cylinders', 'Convert shop cylinders between empty and full, with reason and history'],
    ['Cylinder Types', 'Define codes, capacities and empty-cylinder prices; several types may share one capacity'],
    ['Stock Adjustment & History', 'Controlled corrections of a cylinder or a cylinder count, with reason and history'],
    ['Inventory Controls & Gas Wastage', 'Stock validation policy and recording of gas lost, valued at cost'],
  ] } },
  { img: '07-inventory', caption: 'Inventory: current gas, filled / part-filled / empty cylinders and stock by cylinder type' },
  { img: '08-opening-inventory', caption: 'Opening Inventory with Excel template and import' },

  { h2: '4.6  Gas Decanting' },
  { bullets: [
    'Move gas from source cylinders into empty or part-filled target cylinders, chosen by type and count or by ticking exact cylinders',
    'Fill each target to full, or a set number of KG each',
    'Record gas lost during the transfer with a reason; it is valued at cost and shown in the wastage report',
    'A Check panel shows exactly what will happen before saving; any decanting can be voided and fully reversed',
  ] },
  { img: '11-gas-decanting', caption: 'Gas Decanting: take gas from, put gas into, gas lost and a live check before saving' },

  { h2: '4.7  Multi-Branch Operations & Stock Transfers' },
  { bullets: [
    'One Head Office and any number of branches in one system; users pick a branch at sign-in and can switch from the top bar',
    'Each user can have a different role in each branch',
    'Stock transfers: dispatch filled and empty cylinders to another branch; they show as in transit until the receiving branch confirms',
    'Customers can be shared by all branches or belong to one branch, with credit checked per branch or company-wide',
    'Reports for one branch or the whole company',
  ] },
  { img: '32-branch-select', caption: 'Branch selection at sign-in' },
  { img: '15-new-transfer', caption: 'New Stock Transfer: filled and empty cylinders per type, with exact-cylinder selection' },

  { h2: '4.8  Customers, Credit & Cylinder Custody' },
  { bullets: [
    'Customer master with price list (retail, wholesale or shop default), credit limit, opening balance and home branch',
    'Import customers from Excel',
    'Customer ledger with opening balance, every sale and receipt, and current balance; export to PDF or share on WhatsApp',
    'Special rates per customer, with start date and history',
    'Cylinder Custody & Deposits report: which customer holds which cylinders and how much deposit is held',
  ] },
  { img: '17-customers', caption: 'Customers / Parties with Excel import, ledgers and special rates' },

  { h2: '4.9  LPG Rates & Pricing' },
  { bullets: [
    'Retail and wholesale price lists: gas per KG, gas per full cylinder and empty cylinder price, per cylinder type',
    'Special customer rates take priority for that customer',
    'Every new price has an Effective From date and time; schedule tomorrow\'s price today',
    'Prices are never overwritten: the old price stays in history and posted sales keep the price they were sold at',
  ] },
  { img: '26-lpg-rates', caption: 'LPG Rates: retail grid with scheduled start, Stop and full history' },

  { h2: '4.10  Cash, Expenses & Loans' },
  { bullets: [
    'Counter cash sessions: open with a float, see every cash in and out, move cash, and close with a count',
    'Choose one session per day, or sessions that stay open until closed',
    'Expenses by category with date filter, totals and PDF export',
    'Loans: money borrowed from lenders, repayments and each lender\'s ledger, kept as a liability, never as income',
  ] },
  { img: '19-counter-cash', caption: 'Counter Cash session' },

  { h2: '4.11  Profit & Cost Control' },
  { bullets: [
    'Each purchase and opening stock entry creates cost lots for gas (per KG) and cylinders',
    'Every sale consumes cost lots by the branch\'s chosen method: FIFO, LIFO or Weighted Average',
    'Gross profit per sale, per customer and per period, with drill-down to the purchase lot used',
    'Gas lost in decanting or wastage is charged at cost, so profit is never overstated',
  ] },

  { h2: '4.12  Reports & Audit' },
  { table: { head: ['Report', 'What it shows'], widths: [32, 68], rows: [
    ['Sales & Daily Report', 'Sales, purchases, payment modes and security deposits for any period and branch'],
    ['Daily Stock / Inventory Detail', 'Gas stock, filled and empty counts, stock by cylinder type and part-used cylinders'],
    ['Cylinder Custody & Deposits', 'Cylinders held by customers and deposits held'],
    ['Customer Balances by Branch', 'Receivables per customer for one branch or the whole company'],
    ['Customer and Supplier Ledgers', 'Full statement with opening balance, exportable to PDF'],
    ['Audit Log', 'Who did what, when, in which branch, with old and new values'],
  ] } },
  { img: '22-reports', caption: 'Sales & Daily Reports with branch scope and links to stock, custody and balance reports' },
  { img: '23-inventory-detail', caption: 'Inventory Detail Report' },

  { h2: '4.13  Users, Roles & Security' },
  { bullets: [
    'Users with a role per branch: Administrator, Manager, Cashier or your own roles',
    'Editable permissions for each role; menus hide everything a user is not allowed to use',
    'Sensitive actions (voids, rate changes, back-dating, System Date) need their own permission and a reason',
    'Every financial posting is saved completely or not at all, so a power cut or network drop never leaves half an entry',
  ] },
  { img: '28-users-roles', caption: 'Users and role permissions' },

  { h2: '4.14  Settings, Backup & Online Sync' },
  { bullets: [
    'Shop Settings per branch: POS defaults, pricing, inventory control, cash and payments, cylinder custody, security and void rules, receipt printing',
    'System Date per branch for controlled entry of past days, with checks that keep history consistent',
    'Database backup and restore, with download and email of backups',
    'Online Database Sync: a shop running locally copies its data to an online database every hour, so the owner can check the business from anywhere',
  ] },
  { img: '29-shop-settings', caption: 'Shop Settings: POS & Sales tab' },

  { h2: '4.15  English and Urdu Interface' },
  { p: 'Every screen, menu and message is available in English and Urdu. Urdu uses a full right-to-left layout. Each user can switch language with one click from the top bar.' },
  { img: '35-dashboard-urdu', caption: 'The dashboard in Urdu with right-to-left layout' },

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
    ['Data integrity', 'Every financial posting runs as one database transaction. Stock is derived from physical cylinders and movement history, never typed in.'],
    ['Audit trail', 'Posted entries are voided, not deleted. Each void needs a reason and is recorded with user, time and branch.'],
    ['Backup', 'Backups on demand, an automatic safety backup before every restore, and download or email of backup files.'],
    ['Upgrades', 'Versioned database upgrades keep your data intact when new features are released.'],
    ['Licensing', 'On-premise installations are licensed to the client machine.'],
    ['Support tools', 'Optional diagnostics log that the support team can use to resolve issues quickly, with passwords and secrets masked.'],
  ] } },

  { h1: 'Implementation Plan' },
  { p: 'A typical single-branch implementation takes about two weeks; each extra branch usually adds two to three days. Timelines are agreed with you before work starts.' },
  { steps: [
    { t: 'Discovery', w: 'Days 1–2', d: 'Understand your branches, cylinder types, price lists, customers, credit practice and reports you need.' },
    { t: 'Setup & configuration', w: 'Days 3–5', d: 'Install (cloud, on-premise or hybrid), configure branches, users, roles, cylinder types, rates and shop settings.' },
    { t: 'Data migration', w: 'Days 5–8', d: 'Import customers, suppliers, opening stock, opening balances and cylinders already with customers.' },
    { t: 'Training', w: 'Days 8–10', d: 'Hands-on training for owners, managers and counter staff, in English or Urdu.' },
    { t: 'Go-live & support', w: 'Day 10 onward', d: 'Parallel run, go-live, and close support during the first weeks of use.' },
  ] },

  { h1: 'Commercial Proposal' },
  { p: 'Prices can be quoted in Pakistani Rupees (PKR) or US Dollars (USD). The figures below are placeholders to be completed for each client.' },
  { table: { head: ['Package', 'Includes', 'One-time (PKR / USD)', 'Annual support (PKR / USD)'], widths: [18, 42, 20, 20], rows: [
    ['Single Branch', 'All modules for one shop, up to [N] users, installation, data migration and training', '[Amount]', '[Amount]'],
    ['Multi-Branch', 'Head Office plus up to [N] branches, stock transfers and branch reports', '[Amount]', '[Amount]'],
    ['Enterprise', 'Unlimited branches, cloud or hybrid hosting, priority support and custom reports', '[Amount]', '[Amount]'],
  ] } },
  { bullets: [
    'Cloud hosting: [included / billed monthly at Amount]',
    'Additional branch: [Amount]; additional training day: [Amount]',
    'Payment terms: [for example 50% on order, 50% on go-live]',
    'Taxes: [as applicable in your country]',
    'Validity of this proposal: [30] days from the date above',
  ] },
  { h2: 'Support & Maintenance' },
  { bullets: [
    'Help by phone, WhatsApp and email during [business hours, days]',
    'Bug fixes and regular feature updates during the support period',
    'Remote assistance and data health checks',
    'Optional on-site visits: [terms]',
  ] },

  { h1: 'Why Perfect LPG' },
  { cards: [
    { t: 'Designed for the LPG trade', d: 'Not a general POS adapted for gas. Cylinders, KG, deposits, custody and decanting are part of the core.' },
    { t: 'Controls that stop leakage', d: 'Every cylinder, KG, rupee and rate change is traceable to a user, a reason and a time.' },
    { t: 'Grows with you', d: 'Start with one shop and add branches, users and cylinder types without changing systems.' },
    { t: 'Works your way', d: 'Cloud, on-premise or hybrid; English or Urdu; central or branch purchasing; FIFO, LIFO or Average cost.' },
  ] },
  { callout: { t: 'Next step: a live demo on your own data', d: 'We will set up a demo with your cylinder types, rates and a few of your customers, so your team can try the system before deciding.' } },
  { contact: true },
];
