import { Button } from '@/components/ui/button';
import { useTranslation } from 'react-i18next';
import { FileDown } from 'lucide-react';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { toast } from 'sonner';
import axios from 'axios';

export const invoiceActionButtons = (data?: any) => {
    const { t } = useTranslation();
    
    if (!data?.invoice_id) {
        return [];
    }
    
    // Check if user has permission to manage e-invoices
    if (!data?.auth?.user?.permissions?.includes('manage-einvoice')) {
        return [];
    }

    const handleDownload = async () => {
        try {
            const response = await axios.get(route('invoice.download', data.invoice_id), {
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                }
            });
            
            const xmlData = response.data;
           
            // Generate XML content
            const xmlContent = generateXML(xmlData);
            
            // Download XML file
            const blob = new Blob([xmlContent], { type: 'application/xml' });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = `${xmlData.invoiceNumber}.xml`;
            a.click();
            URL.revokeObjectURL(url);
        } catch (error) {
            
            if (error.response?.data?.error) {
                toast.error(error.response.data.error);
            } else {
                toast.error('Failed to generate E-Invoice. Please try again.');
            }
        }
    };

    // Names and addresses can contain & or <, which would break or change the file.
    const xml = (value: any) => String(value ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

    const generateXML = (data: any) => {
        const { invoice, customer, totalTaxPrice, totalTaxRate, productname, invoiceNumber, currency, companySettings } = data;
        
        return `<?xml version="1.0" encoding="UTF-8"?>
<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"
    xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2"
    xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2">
    <cbc:CustomizationID>urn:cen.eu:en16931:2017#compliant#urn:fdc:peppol.eu:2017:poacc:billing:3.0</cbc:CustomizationID>
    <cbc:ProfileID>urn:fdc:peppol.eu:2017:poacc:billing:01:1.0</cbc:ProfileID>
    <cbc:ID>${xml(invoiceNumber)}</cbc:ID>
    <cbc:IssueDate>${xml(invoice.invoice_date)}</cbc:IssueDate>
    <cbc:DueDate>${xml(invoice.due_date)}</cbc:DueDate>
    <cbc:InvoiceTypeCode>380</cbc:InvoiceTypeCode>
    <cbc:DocumentCurrencyCode>${xml(currency)}</cbc:DocumentCurrencyCode>
    <cbc:TaxCurrencyCode>${xml(currency)}</cbc:TaxCurrencyCode>
    <cbc:BuyerReference>${xml(invoiceNumber)}</cbc:BuyerReference>
    <cac:AccountingSupplierParty>
        <cac:Party>
            <cbc:EndpointID schemeID="${xml(companySettings.electronic_address_schema)}">${xml(companySettings.electronic_address)}</cbc:EndpointID>            
            <cac:PostalAddress>
                <cbc:StreetName>${xml(companySettings.company_address || '')}</cbc:StreetName>
                <cbc:CityName>${xml(companySettings.company_city || '')}</cbc:CityName>
                <cbc:PostalZone>${xml(companySettings.company_zipcode || '')}</cbc:PostalZone>
                <cac:Country>
                    <cbc:IdentificationCode>${xml((companySettings.company_country || '').substring(0, 2).toUpperCase())}</cbc:IdentificationCode>
                </cac:Country>
            </cac:PostalAddress>
            <cac:PartyTaxScheme>
                <cbc:CompanyID>${xml(companySettings.tax_number || '')}</cbc:CompanyID>
                <cac:TaxScheme>
                    <cbc:ID>${xml(companySettings.tax_type || '')}</cbc:ID>
                </cac:TaxScheme>
            </cac:PartyTaxScheme>
            <cac:PartyLegalEntity>
                <cbc:RegistrationName>${xml(companySettings.company_name || '')}</cbc:RegistrationName>
                <cbc:CompanyID schemeID="${xml(companySettings.company_id_schema || '')}">${xml(companySettings.company_id || '')}</cbc:CompanyID>
            </cac:PartyLegalEntity>
        </cac:Party>
    </cac:AccountingSupplierParty>
    <cac:AccountingCustomerParty>
        <cac:Party>
            <cbc:EndpointID schemeID="${xml(customer.electronic_address_scheme || '')}">${xml(customer.electronic_address || '')}</cbc:EndpointID>
            <cac:PostalAddress>
                <cac:Country>
                    <cbc:IdentificationCode>${xml(customer.billing_address?.country_code || (customer.billing_address?.country || '').substring(0, 2).toUpperCase())}</cbc:IdentificationCode>
                </cac:Country>
            </cac:PostalAddress>
            <cac:PartyLegalEntity>
                <cbc:RegistrationName>${xml(customer.company_name || customer.contact_person_name || 'Customer Name')}</cbc:RegistrationName>
            </cac:PartyLegalEntity>
        </cac:Party>
    </cac:AccountingCustomerParty>
    <cac:TaxTotal>
        <cbc:TaxAmount currencyID="${xml(currency)}">${xml(totalTaxPrice || '')}</cbc:TaxAmount>
        <cac:TaxSubtotal>
            <cbc:TaxableAmount currencyID="${xml(currency)}">${xml(invoice.subtotal || '')}</cbc:TaxableAmount>
            <cbc:TaxAmount currencyID="${xml(currency)}">${xml(totalTaxPrice || '')}</cbc:TaxAmount>
            <cac:TaxCategory>
                <cbc:ID>S</cbc:ID>
                <cbc:Percent>${xml(totalTaxRate || '')}</cbc:Percent>
                <cac:TaxScheme>
                    <cbc:ID>${xml(companySettings.tax_type || '')}</cbc:ID>
                </cac:TaxScheme>
            </cac:TaxCategory>
        </cac:TaxSubtotal>
    </cac:TaxTotal>
    <cac:LegalMonetaryTotal>
        <cbc:LineExtensionAmount currencyID="${xml(currency)}">${xml(invoice.subtotal || '')}</cbc:LineExtensionAmount>
        <cbc:TaxExclusiveAmount currencyID="${xml(currency)}">${xml(invoice.subtotal || '')}</cbc:TaxExclusiveAmount>
        <cbc:TaxInclusiveAmount currencyID="${xml(currency)}">${xml(invoice.total_amount || '')}</cbc:TaxInclusiveAmount>
        <cbc:PayableAmount currencyID="${xml(currency)}">${xml(invoice.total_amount || '')}</cbc:PayableAmount>
    </cac:LegalMonetaryTotal>
    <cac:InvoiceLine>
        <cbc:ID>1</cbc:ID>
        <cbc:InvoicedQuantity unitCode="C62">1</cbc:InvoicedQuantity>
        <cbc:LineExtensionAmount currencyID="${xml(currency)}">${xml(invoice.subtotal || '')}</cbc:LineExtensionAmount>
        <cac:Item>
            <cbc:Name>${xml(productname || '')}</cbc:Name>
            <cac:ClassifiedTaxCategory>
                <cbc:ID>S</cbc:ID>
                <cbc:Percent>${xml(totalTaxRate || '')}</cbc:Percent>
                <cac:TaxScheme>
                    <cbc:ID>${xml(companySettings.tax_type || '')}</cbc:ID>
                </cac:TaxScheme>
            </cac:ClassifiedTaxCategory>
        </cac:Item>
        <cac:Price>
            <cbc:PriceAmount currencyID="${xml(currency)}">${xml(invoice.total_amount || '')}</cbc:PriceAmount>
        </cac:Price>
    </cac:InvoiceLine>
</Invoice>`;
    };

    return [{
        id: 'einvoice-download',
        order: 10,
        component: (
            <Tooltip delayDuration={0}>
                <TooltipTrigger asChild>
                    <Button
                        key="einvoice-download"
                        onClick={handleDownload}
                        variant="ghost"
                        size="sm"
                        className="h-8 w-8 p-0 text-blue-600 dark:text-blue-300 hover:text-blue-700 dark:hover:text-blue-300"
                    >
                        <FileDown className="h-4 w-4" />
                    </Button>
                </TooltipTrigger>
                <TooltipContent>
                    <p>{t('Generate E-invoice')}</p>
                </TooltipContent>
            </Tooltip>
        )
    }];
};