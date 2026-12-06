import React, { useRef } from 'react';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Button } from '@/components/ui/button';
import { Printer, Download, CheckCircle } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { formatCurrency, formatDate, formatTime } from '@/utils/helpers';
import { printReceipt } from './PrintReceipt';
import { downloadReceiptPDF } from './DownloadReceipt';

interface ReceiptModalProps {
    isOpen: boolean;
    onClose: () => void;
    completedSale: any;
    globalSettings: any;
}

export default function ReceiptModal({ isOpen, onClose, completedSale, globalSettings }: ReceiptModalProps) {
    const { t } = useTranslation();
    const receiptRef = useRef<HTMLDivElement>(null);

    const handlePrint = () => {
        printReceipt(completedSale, globalSettings);
    };

    const handleDownload = () => {
        downloadReceiptPDF(completedSale, globalSettings);
    };

    if (!completedSale) return null;

    return (
        <Dialog open={isOpen} onOpenChange={onClose}>
            <DialogContent className="max-w-[95vw] sm:max-w-md max-h-[90vh] overflow-y-auto backdrop-blur-none dark:bg-black dark:border-gray-700 p-4 sm:p-6">
                <DialogHeader className="no-print dark:border-gray-700">
                    <DialogTitle className="flex items-center justify-center text-green-600 dark:text-green-400 text-center">
                        <CheckCircle className="h-5 w-5 sm:h-6 sm:w-6 mr-2 rtl:mr-0 rtl:ml-2 flex-shrink-0" />
                        <span>{t('Sale Completed Successfully!')}</span>
                    </DialogTitle>
                </DialogHeader>

                <div className="space-y-4">
                    {/* Success Message */}
                    <div className="text-center bg-green-50 dark:bg-green-950 p-3 sm:p-4 rounded-lg no-print">
                        <p className="text-green-800 dark:text-green-400 font-medium text-xs sm:text-sm">{t('Your transaction has been processed successfully.')}</p>
                        <p className="text-green-600 dark:text-green-400 text-xs sm:text-sm mt-1">{t('Receipt Number')}: {completedSale.pos_number}</p>
                    </div>

                    {/* Thermal Receipt Preview */}
                    <div ref={receiptRef} className="mx-auto w-72 max-w-full bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-700 shadow-lg font-mono text-xs leading-tight print-area print-receipt dark:text-gray-100">
                        <div className="p-3">
                            {/* Header */}
                            <div className="text-center mb-3">
                                <div className="font-bold text-base tracking-wider mb-1 text-gray-900 dark:text-gray-100">{globalSettings?.company_name || 'COMPANY NAME'}</div>
                                <div className="text-xs leading-relaxed text-gray-700 dark:text-gray-400">
                                    <div>{globalSettings?.company_address || 'Company Address'}</div>
                                    <div>{globalSettings?.company_city || 'City'}, {globalSettings?.company_state || 'State'}</div>
                                    <div>{globalSettings?.company_country || 'Country'} - {globalSettings?.company_zipcode || 'Zipcode'}</div>
                                </div>
                            </div>

                            {/* Separator */}
                            <div className="text-center my-2">
                                <div className="border-t-2 border-dashed border-gray-400 dark:border-gray-600"></div>
                            </div>

                            {/* Receipt Info */}
                            <div className="mb-3">
                                <div className="flex justify-between py-0.5 text-gray-800 dark:text-gray-300">
                                    <span className="font-medium">{t('Receipt')}:</span>
                                    <span className="font-bold text-gray-900 dark:text-gray-100">{completedSale.pos_number}</span>
                                </div>
                                <div className="flex justify-between py-0.5 text-gray-800 dark:text-gray-300">
                                    <span className="font-medium">{t('Date')}:</span>
                                    <span className="text-gray-900 dark:text-gray-100">{formatDate(new Date())}</span>
                                </div>
                                <div className="flex justify-between py-0.5 text-gray-800 dark:text-gray-300">
                                    <span className="font-medium">{t('Customer')}:</span>
                                    <span className="truncate ml-2 font-medium text-gray-900 dark:text-gray-100">{completedSale.customer?.name || t('Walk-in')}</span>
                                </div>
                            </div>

                            {/* Separator */}
                            <div className="text-center my-2">
                                <div className="border-t-2 border-dashed border-gray-400 dark:border-gray-600"></div>
                            </div>

                            {/* Items */}
                            <div className="mb-3">
                                {completedSale.items.map((item: any) => {
                                    const itemSubtotal = item.price * item.quantity;
                                    const itemDiscount = item.item_discount_amount || 0;
                                    const discountedSubtotal = itemSubtotal - itemDiscount;
                                    let itemTaxAmount = 0;
                                    let taxDisplay = '';
                                    if (item.taxes && item.taxes.length > 0) {
                                        const taxNames = item.taxes.map((tax: any) => {
                                            itemTaxAmount += (discountedSubtotal * tax.rate) / 100;
                                            return `${tax.name} (${tax.rate}%)`;
                                        });
                                        taxDisplay = taxNames.join(', ');
                                    } else {
                                        taxDisplay = '-';
                                    }
                                    return (
                                        <div key={item.id} className="mb-3 pb-2 border-b border-dotted border-gray-300 dark:border-gray-700">
                                            <div className="font-bold text-sm mb-1 truncate text-gray-900 dark:text-gray-100">{item.name}</div>
                                            <div className="space-y-0.5 text-xs text-gray-700 dark:text-gray-400">
                                                <div className="flex justify-between">
                                                    <span>{t('Qty')}:</span>
                                                    <span className="font-medium text-gray-900 dark:text-gray-300">{item.quantity}</span>
                                                </div>
                                                <div className="flex justify-between">
                                                    <span>{t('Price')}:</span>
                                                    <span className="font-medium text-gray-900 dark:text-gray-300">{formatCurrency(item.price)}</span>
                                                </div>
                                                <div className="flex justify-between">
                                                    <span>{t('Subtotal')}:</span>
                                                    <span className="font-medium text-gray-900 dark:text-gray-300">{formatCurrency(itemSubtotal)}</span>
                                                </div>
                                                {itemDiscount > 0 && (
                                                    <div className="flex justify-between text-green-600 dark:text-green-400">
                                                        <span>{t('Discount')}:</span>
                                                        <span className="font-medium">-{formatCurrency(itemDiscount)}</span>
                                                    </div>
                                                )}
                                                <div className="flex justify-between">
                                                    <span>{t('Tax')}:</span>
                                                    <span className="font-medium text-gray-900 dark:text-gray-300">{taxDisplay}</span>
                                                </div>
                                                <div className="flex justify-between">
                                                    <span>{t('Tax Amount')}:</span>
                                                    <span className="font-medium text-gray-900 dark:text-gray-300">{formatCurrency(itemTaxAmount)}</span>
                                                </div>
                                                <div className="flex justify-between font-bold border-t border-dotted border-gray-300 dark:border-gray-700 pt-1 text-gray-900 dark:text-gray-100">
                                                    <span>{t('Total')}:</span>
                                                    <span>{formatCurrency(discountedSubtotal + itemTaxAmount)}</span>
                                                </div>
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>

                            <div className="mb-3">
                                <div className="flex justify-between py-2 text-base font-bold border-t-2 border-double border-gray-600 dark:border-gray-500 text-gray-900 dark:text-gray-100">
                                    <span>{t('Total')}:</span>
                                    <span className="text-lg">{formatCurrency(completedSale.total)}</span>
                                </div>
                            </div>

                            {/* Separator */}
                            <div className="text-center my-2">
                                <div className="border-t-2 border-dashed border-gray-400 dark:border-gray-600"></div>
                            </div>

                            {/* Footer */}
                            <div className="text-center">
                                <div className="text-xs font-medium text-gray-800 dark:text-gray-300">{t('★ Thank you for your business! ★')}</div>
                                <div className="text-xs mt-1 opacity-75 text-gray-600 dark:text-gray-500">{formatTime(new Date().toTimeString().slice(0, 5))}</div>
                            </div>
                        </div>
                    </div>

                    {/* Action Buttons */}
                    <div className="flex flex-wrap justify-end gap-2 no-print mt-2">
                        <Button onClick={handleDownload} className="bg-green-500 hover:bg-green-700 dark:bg-green-600 dark:hover:bg-green-700 text-white dark:text-white flex-1 sm:flex-none text-xs sm:text-sm h-9 sm:h-10">
                            <Download className="h-4 w-4 mr-2 rtl:mr-0 rtl:ml-2 flex-shrink-0" />
                            {t('Download PDF')}
                        </Button>
                        <Button onClick={handlePrint} className="bg-blue-500 hover:bg-blue-700 dark:bg-blue-600 dark:hover:bg-blue-700 text-white dark:text-white flex-1 sm:flex-none text-xs sm:text-sm h-9 sm:h-10">
                            <Printer className="h-4 w-4 mr-2 rtl:mr-0 rtl:ml-2 flex-shrink-0" />
                            {t('Print')}
                        </Button>
                        <Button type="button" variant="outline" onClick={onClose} className="w-full sm:w-auto text-xs sm:text-sm h-9 sm:h-10 dark:border-gray-600 dark:text-gray-300 dark:hover:bg-gray-800 dark:hover:border-gray-500">
                            {t('Close')}
                        </Button>
                    </div>
                </div>
            </DialogContent>
        </Dialog>
    );
}
