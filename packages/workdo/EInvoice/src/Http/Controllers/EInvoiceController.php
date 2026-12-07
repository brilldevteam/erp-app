<?php

namespace Workdo\EInvoice\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\SalesInvoice;
use Workdo\Account\Models\Customer;

class EInvoiceController extends Controller
{
    public function download($id)
    {
        if (!Auth::user()->can('view-sales-invoices') || !Auth::user()->can('manage-einvoice')) {
            return response()->json(['error' => __('Permission denied')], 403);
        }

        // Only the current company's invoices; another company's invoice is reported as not found.
        $invoice = SalesInvoice::with(['items.product', 'customerDetails'])
            ->whereKey($id)
            ->where('created_by', creatorId())
            ->first();
        if (!$invoice) {
            return response()->json(['error' => 'Invoice not found'], 404);
        }

        // Same rule as the invoice page: without "any", only invoices the person made or received.
        $user = Auth::user();
        $isCreator = $invoice->creator_id == $user->id;
        $isCustomer = $invoice->customer_id == $user->id && !($user->type === 'client' && $invoice->status === 'draft');
        if (!$user->can('manage-any-sales-invoices') && !($user->can('manage-own-sales-invoices') && ($isCreator || $isCustomer))) {
            return response()->json(['error' => __('Permission denied')], 403);
        }

        $customer = $invoice->customerDetails;
        if (!$customer) {
            return response()->json(['error' => 'Customer not found'], 404);
        }

        $items = $invoice->items;
        $totalTaxPrice = $invoice->tax_amount;
        $totalTaxRate = 0;
        $productname = '';

        foreach ($items as $item) {
            $totalTaxRate += $item->tax_percentage;
            if ($item->product) {
                $productname = $item->product->name;
            }
        }

        if (empty($customer->electronic_address) || empty($customer->electronic_address_scheme)) {

            return response()->json(['error' => 'Please set the proper setting in Customer.'], 400);
        }

        $invoice_number = $invoice->invoice_number;
        
        return response()->json([
            'invoice' => [
                'id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'invoice_date' => $invoice->invoice_date->format('Y-m-d'),
                'due_date' => $invoice->due_date->format('Y-m-d'),
                'subtotal' => $invoice->subtotal,
                'tax_amount' => $invoice->tax_amount,
                'total_amount' => $invoice->total_amount,
            ],
            'customer' => $customer->only(['company_name', 'contact_person_name', 'billing_address', 'electronic_address', 'electronic_address_scheme']),
            'totalTaxPrice' => $totalTaxPrice,
            'totalTaxRate' => $totalTaxRate,
            'productname' => $productname,
            'invoiceNumber' => $invoice_number,
            'currency' => $invoice->currency_code ?: company_setting('defaultCurrency'),
            'companySettings' => [
                'electronic_address_schema' => company_setting('electronic_address_schema'),
                'electronic_address' => company_setting('electronic_address'),
                'tax_number' => company_setting('tax_number'),
                'tax_type' => company_setting('tax_type'),
                'company_id_schema' => company_setting('company_id_schema'),
                'company_id' => company_setting('company_id'),
                'company_name' => company_setting('company_name') ?: \App\Models\User::find(creatorId())?->name,
                'company_address' => company_setting('company_address'),
                'company_city' => company_setting('company_city'),
                'company_zipcode' => company_setting('company_zipcode'),
                'company_country' => company_setting('company_country'),
            ]
        ]);
    }
}