<?php

/*
 * Industry profiles: what a company sees depends on its industry. One industry per company, stored as the company
 * setting `industry` (no migration). Plans (price, users) stay separate; this only limits what is switched on.
 *
 *  addons : allow-list of packages/workdo module names for this industry; null = no limit (today's behaviour).
 *  apps   : workspace app ids (resources/js/utils/workspace/module-rules.json) shown in the menu; null = all.
 *  hidden_pages : URL prefixes removed from the workspace menu inside a shown app.
 *  labels : words shown instead of the default ones (key = English word). Applied everywhere an English word goes through t().
 *  categories : starter item categories created once for a company that has none ([name, colour]). No chart of accounts or tax is seeded: that needs the company's accountant.
 *  needs  : the onboarding checklist. Each need switches add-ons and apps on. Add-ons or apps no need lists always stay on;
 *           a need the company did not tick switches its add-ons and apps off (unless another ticked need lists them).
 *
 * Packages in `always_addons` and the apps in `always_apps` stay on for every industry.
 */
return [
    'default' => 'general',

    // Companies created before this date are never sent through the onboarding wizard (existing customers).
    'onboarding_since' => '2026-12-13',

    'always_addons' => ['ProductService', 'LandingPage', 'Workflow', 'NoticeBoard', 'Stripe', 'Paypal'],
    'always_apps' => ['admin', 'tools'],

    // Restaurant-only POS pages (tables, floor, kitchen, dine-in orders): hidden for every industry not listed here.
    'restaurant_pages' => ['/pos/floor', '/pos/kitchen', '/pos/tables', '/pos/dine-in'],
    'restaurant_industries' => ['restaurant'],

    // BOQ, progress claims and retention (Projects): only for these industries.
    'boq_industries' => ['construction'],

    'profiles' => [
        'general' => [
            'name' => 'General',
            'description' => 'Everything: all apps and add-ons the plan includes.',
            'addons' => null,
            'apps' => null,
            'hidden_pages' => [],
            'labels' => [],
        ],

        'restaurant' => [
            'name' => 'Restaurant & Cafe',
            'description' => 'POS, menu items and recipes, stock, purchasing, staff and accounts.',
            'addons' => ['Account', 'DoubleEntry', 'Pos', 'ProductService', 'PurchaseOrder', 'Hrm', 'PettyCashManagement', 'Assets', 'Quotation'],
            'apps' => ['sales', 'purchases', 'inventory', 'pos', 'banking', 'accounting', 'reports', 'hr'],
            'hidden_pages' => [],
            'labels' => ['Products' => 'Menu Items', 'Product' => 'Menu Item'],
            'categories' => [['Starters', '#F59E0B'], ['Main Courses', '#EF4444'], ['Beverages', '#3B82F6'], ['Desserts', '#EC4899'], ['Ingredients', '#10B981']],
            'needs' => [
                'counter' => ['label' => 'Sell at the counter', 'hint' => 'Point of sale, receipts and daily takings', 'addons' => ['Pos'], 'apps' => ['pos']],
                'stock' => ['label' => 'Menu items, recipes and stock', 'hint' => 'Track ingredients and what each dish uses', 'addons' => [], 'apps' => ['inventory']],
                'purchasing' => ['label' => 'Buy from suppliers', 'hint' => 'Purchase orders, supplier bills and payments', 'addons' => ['PurchaseOrder'], 'apps' => ['purchases']],
                'staff' => ['label' => 'Staff, attendance and payroll', 'hint' => 'Employees, shifts, leave and salaries', 'addons' => ['Hrm'], 'apps' => ['hr']],
                'quotes' => ['label' => 'Quotations and catering orders', 'hint' => 'Send quotes and turn them into invoices', 'addons' => ['Quotation'], 'apps' => []],
                'petty' => ['label' => 'Petty cash and assets', 'hint' => 'Small cash spending and equipment register', 'addons' => ['PettyCashManagement', 'Assets'], 'apps' => []],
            ],
        ],

        'construction' => [
            'name' => 'Construction & Contracting',
            'description' => 'Projects and sites, quotations, contracts, subcontractor purchasing, staff and accounts.',
            'addons' => ['Account', 'DoubleEntry', 'ProductService', 'PurchaseOrder', 'Taskly', 'Timesheet', 'Hrm', 'Contract', 'ContractTemplate', 'Quotation', 'Retainer', 'PettyCashManagement', 'Assets', 'BudgetPlanner', 'Lead'],
            'apps' => ['sales', 'purchases', 'inventory', 'banking', 'accounting', 'reports', 'hr', 'crm', 'projects'],
            'hidden_pages' => [],
            'labels' => ['Customers' => 'Clients', 'Customer' => 'Client', 'Projects' => 'Sites & Projects', 'Project' => 'Site / Project'],
            'categories' => [['Materials', '#F59E0B'], ['Labour', '#3B82F6'], ['Equipment Hire', '#8B5CF6'], ['Subcontract Work', '#EF4444'], ['Consumables', '#10B981']],
            'needs' => [
                'projects' => ['label' => 'Projects and sites', 'hint' => 'Tasks, milestones, site progress and costs', 'addons' => ['Taskly'], 'apps' => ['projects']],
                'timesheets' => ['label' => 'Timesheets', 'hint' => 'Hours worked by staff and crews', 'addons' => ['Timesheet'], 'apps' => []],
                'quotes' => ['label' => 'Quotations and contracts', 'hint' => 'Tenders, quotations, contracts and retainers', 'addons' => ['Quotation', 'Contract', 'ContractTemplate', 'Retainer'], 'apps' => []],
                'leads' => ['label' => 'Leads and tenders pipeline', 'hint' => 'Track enquiries and deals before they are won', 'addons' => ['Lead'], 'apps' => ['crm']],
                'purchasing' => ['label' => 'Materials and subcontractors', 'hint' => 'Purchase orders and supplier or subcontractor bills', 'addons' => ['PurchaseOrder'], 'apps' => ['purchases']],
                'stock' => ['label' => 'Materials stock', 'hint' => 'Items, warehouses and transfers', 'addons' => [], 'apps' => ['inventory']],
                'staff' => ['label' => 'Staff, attendance and payroll', 'hint' => 'Employees, leave and salaries', 'addons' => ['Hrm'], 'apps' => ['hr']],
                'budgets' => ['label' => 'Budgets', 'hint' => 'Plan and watch spending', 'addons' => ['BudgetPlanner'], 'apps' => []],
                'petty' => ['label' => 'Petty cash and assets', 'hint' => 'Site cash and equipment register', 'addons' => ['PettyCashManagement', 'Assets'], 'apps' => []],
            ],
        ],

        'accounting' => [
            'name' => 'Accounting & Audit Firm',
            'description' => 'Client billing, retainers, timesheets, engagements, books and reports.',
            'addons' => ['Account', 'DoubleEntry', 'PurchaseOrder', 'Retainer', 'Timesheet', 'Taskly', 'Hrm', 'Contract', 'ContractTemplate', 'Quotation', 'PettyCashManagement', 'Assets', 'BudgetPlanner', 'SmartReports', 'EInvoice', 'Lead'],
            'apps' => ['sales', 'purchases', 'banking', 'accounting', 'reports', 'hr', 'crm', 'projects'],
            'hidden_pages' => [],
            'labels' => ['Customers' => 'Clients', 'Customer' => 'Client', 'Projects' => 'Engagements', 'Project' => 'Engagement'],
            'categories' => [['Audit & Assurance', '#3B82F6'], ['Bookkeeping', '#10B981'], ['Tax Services', '#F59E0B'], ['Advisory', '#8B5CF6'], ['Company Formation', '#EC4899']],
            'needs' => [
                'billing' => ['label' => 'Client billing and retainers', 'hint' => 'Quotations, monthly retainers and invoices', 'addons' => ['Retainer', 'Quotation'], 'apps' => []],
                'engagements' => ['label' => 'Engagements and timesheets', 'hint' => 'Client jobs, tasks and billable hours', 'addons' => ['Taskly', 'Timesheet'], 'apps' => ['projects']],
                'leads' => ['label' => 'Prospects pipeline', 'hint' => 'Leads and proposals', 'addons' => ['Lead'], 'apps' => ['crm']],
                'contracts' => ['label' => 'Engagement letters and contracts', 'hint' => 'Templates and signed contracts', 'addons' => ['Contract', 'ContractTemplate'], 'apps' => []],
                'purchasing' => ['label' => 'Firm expenses and suppliers', 'hint' => 'Supplier bills and payments', 'addons' => ['PurchaseOrder'], 'apps' => ['purchases']],
                'staff' => ['label' => 'Staff and payroll', 'hint' => 'Employees, leave and salaries', 'addons' => ['Hrm'], 'apps' => ['hr']],
                'reports' => ['label' => 'Reports, budgets and e-invoicing', 'hint' => 'Smart reports, budgets and e-invoices', 'addons' => ['SmartReports', 'BudgetPlanner', 'EInvoice'], 'apps' => []],
                'petty' => ['label' => 'Petty cash and assets', 'hint' => 'Small cash spending and equipment register', 'addons' => ['PettyCashManagement', 'Assets'], 'apps' => []],
            ],
        ],

        'retail' => [
            'name' => 'Retail Shop',
            'description' => 'Counter sales, products and barcodes, stock, suppliers, staff and accounts.',
            'addons' => ['Account', 'DoubleEntry', 'Pos', 'ProductService', 'PurchaseOrder', 'Hrm', 'Quotation', 'Lead', 'PettyCashManagement', 'Assets'],
            'apps' => ['sales', 'purchases', 'inventory', 'pos', 'banking', 'accounting', 'reports', 'hr', 'crm'],
            'hidden_pages' => [],
            'labels' => [],
            'categories' => [['Grocery', '#10B981'], ['Electronics', '#3B82F6'], ['Clothing', '#EC4899'], ['Household', '#F59E0B'], ['Accessories', '#8B5CF6']],
            'needs' => [
                'counter' => ['label' => 'Sell at the counter', 'hint' => 'Point of sale, receipts and daily takings', 'addons' => ['Pos'], 'apps' => ['pos']],
                'stock' => ['label' => 'Products and stock', 'hint' => 'Items, barcodes, warehouses and transfers', 'addons' => [], 'apps' => ['inventory']],
                'purchasing' => ['label' => 'Buy from suppliers', 'hint' => 'Purchase orders, supplier bills and payments', 'addons' => ['PurchaseOrder'], 'apps' => ['purchases']],
                'staff' => ['label' => 'Staff, attendance and payroll', 'hint' => 'Employees, shifts, leave and salaries', 'addons' => ['Hrm'], 'apps' => ['hr']],
                'quotes' => ['label' => 'Quotations and wholesale orders', 'hint' => 'Send quotes and turn them into invoices', 'addons' => ['Quotation'], 'apps' => []],
                'leads' => ['label' => 'Customer leads', 'hint' => 'Track enquiries and deals', 'addons' => ['Lead'], 'apps' => ['crm']],
                'petty' => ['label' => 'Petty cash and assets', 'hint' => 'Small cash spending and equipment register', 'addons' => ['PettyCashManagement', 'Assets'], 'apps' => []],
            ],
        ],

        'trading' => [
            'name' => 'Trading & Distribution',
            'description' => 'Import and resale: stock, suppliers, quotations, recurring billing, staff and accounts.',
            'addons' => ['Account', 'DoubleEntry', 'ProductService', 'PurchaseOrder', 'Quotation', 'Contract', 'ContractTemplate', 'RecurringInvoiceBill', 'Lead', 'Hrm', 'PettyCashManagement', 'Assets'],
            'apps' => ['sales', 'purchases', 'inventory', 'banking', 'accounting', 'reports', 'hr', 'crm'],
            'hidden_pages' => [],
            'labels' => [],
            'categories' => [['Imported Goods', '#3B82F6'], ['Local Goods', '#10B981'], ['Raw Materials', '#F59E0B'], ['Finished Goods', '#8B5CF6'], ['Spare Parts', '#EF4444']],
            'needs' => [
                'stock' => ['label' => 'Items and warehouses', 'hint' => 'Stock levels, warehouses and transfers', 'addons' => [], 'apps' => ['inventory']],
                'purchasing' => ['label' => 'Import and supplier purchasing', 'hint' => 'Purchase orders, supplier bills and payments', 'addons' => ['PurchaseOrder'], 'apps' => ['purchases']],
                'quotes' => ['label' => 'Quotations and contracts', 'hint' => 'Quotes, contracts and retainers', 'addons' => ['Quotation', 'Contract', 'ContractTemplate'], 'apps' => []],
                'recurring' => ['label' => 'Recurring invoices and bills', 'hint' => 'Repeat invoices and bills automatically', 'addons' => ['RecurringInvoiceBill'], 'apps' => []],
                'leads' => ['label' => 'Customer leads', 'hint' => 'Track enquiries and deals', 'addons' => ['Lead'], 'apps' => ['crm']],
                'staff' => ['label' => 'Staff, attendance and payroll', 'hint' => 'Employees, leave and salaries', 'addons' => ['Hrm'], 'apps' => ['hr']],
                'petty' => ['label' => 'Petty cash and assets', 'hint' => 'Small cash spending and equipment register', 'addons' => ['PettyCashManagement', 'Assets'], 'apps' => []],
            ],
        ],
    ],
];
