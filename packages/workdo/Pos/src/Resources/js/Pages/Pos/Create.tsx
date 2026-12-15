import { Head, router, usePage, Link } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useState, useEffect, useMemo, useRef } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Badge } from '@/components/ui/badge';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Card, CardContent } from '@/components/ui/card';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Separator } from '@/components/ui/separator';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { ShoppingCart, Search, CreditCard, Plus, Minus, Trash2, X, Home, Printer, FileText, Image, Package, Barcode } from 'lucide-react';
import { getImagePath, formatCurrency,formatDate } from '@/utils/helpers';
import { useFavicon } from '@/hooks/use-favicon';
import { BrandProvider } from '@/contexts/brand-context';
import ReceiptModal from './ReceiptModal';
import { toast } from 'sonner';

interface Customer {
    id: number;
    name: string;
    email: string;
}

interface WarehouseType {
    id: number;
    name: string;
    address: string;
}

interface Category {
    id: number;
    name: string;
    color: string;
}

interface PosDiscount {
    id: number;
    name: string;
    discount_type: 'percentage' | 'fixed';
    discount_value: number;
    min_quantity: number;
    start_date: string;
    end_date: string;
    category_id: number | null;
    product_ids: number[];
}

interface Product {
    id: number;
    name: string;
    sku: string;
    price: number;
    stock: number;
    category?: string;
    category_id?: number | null;
    image?: string;
    taxes?: Array<{
        id: number;
        name: string;
        rate: number;
    }>;
}

interface CartItem extends Product {
    quantity: number;
    item_discount_value?: number;
    // Total discount on the line: rule discount plus any manual discount, never more than the line price.
    item_discount_amount: number;
    // Manual discount typed by staff with the apply-pos-manual-discount permission (money, whole line).
    manual_discount?: number;
}

interface CreateProps {
    customers: Customer[];
    warehouses: WarehouseType[];
    categories: Category[];
    counters: Array<{
        id: number;
        name: string;
        code: string;
        bank_account_id?: number;
    }>;
    discounts: PosDiscount[];
    kitchenOrder?: { id: number; key: string; number: string; table: string | null; items: Array<{ id: number; quantity: number }> } | null;
}

// Mirrors backend getDiscountFromTrait::getApplicableDiscount
function getApplicableDiscount(
    discounts: PosDiscount[],
    productId: number,
    quantity: number,
    categoryId: number | null | undefined,
    price: number,
): PosDiscount | null {
    const today = new Date();
    today.setHours(0, 0, 0, 0);

    const applicable = discounts.filter(d => {
        const start = new Date(d.start_date); start.setHours(0, 0, 0, 0);
        const end   = new Date(d.end_date);   end.setHours(23, 59, 59, 999);
        return start <= today
            && end   >= today
            && d.min_quantity <= quantity
            && (d.product_ids.includes(productId) || d.category_id === (categoryId ?? null));
    });

    // The rule that takes the most money off one unit wins; on a tie the older rule (lower id) wins.
    const perUnit = (d: PosDiscount) => Math.min(d.discount_type === 'percentage' ? (price * d.discount_value) / 100 : d.discount_value, price);
    return applicable.sort((a, b) => (perUnit(b) - perUnit(a)) || (a.id - b.id))[0] ?? null;
}

// Mirrors backend getDiscountFromTrait::calculateDiscountAmount * quantity
function computeItemDiscount(
    discount: PosDiscount | null,
    price: number,
    quantity: number,
    manualDiscount: number = 0,
): { item_discount_value: number; item_discount_amount: number } {
    const perUnit = !discount ? 0 : discount.discount_type === 'percentage'
        ? (price * discount.discount_value) / 100
        : discount.discount_value;
    const amount = Math.min(perUnit * quantity + manualDiscount, price * quantity);
    return { item_discount_value: discount ? discount.discount_value : 0, item_discount_amount: amount };
}

function CreateContent({ customers = [], warehouses = [], categories = [], counters = [], discounts = [], kitchenOrder = null }: CreateProps) {
    const { t } = useTranslation();
    const { adminAllSetting, companyAllSetting, auth } = usePage().props as any;
    useFavicon();

    const isSuperAdmin = auth?.user?.roles?.includes('superadmin');
    const globalSettings = isSuperAdmin ? adminAllSetting : companyAllSetting;

    const [selectedCustomer, setSelectedCustomer] = useState('');
    const [selectedCounter, setSelectedCounter] = useState(() => {
        const saved = sessionStorage.getItem('pos_selected_counter');
        return saved || '';
    });
    const [selectedWarehouse, setSelectedWarehouse] = useState(() => {
        const saved = sessionStorage.getItem('pos_selected_warehouse');
        return saved || (warehouses.length > 0 ? warehouses[0].id.toString() : '');
    });
    const [selectedCategory, setSelectedCategory] = useState<string>('all');
    const [searchTerm, setSearchTerm] = useState('');
    const [skuInput, setSkuInput] = useState('');
    const [products, setProducts] = useState<Product[]>([]);
    const [cart, setCart] = useState<CartItem[]>([]);
    const [loading, setLoading] = useState(false);
    const [imageErrors, setImageErrors] = useState<Record<number, boolean>>({});
    const [activeMobileTab, setActiveMobileTab] = useState<'products' | 'cart'>('products');

    // Compute per-product discount badge data (qty=1) — no API call needed
    const productDiscounts = useMemo(() => {
        const map: Record<number, { item_discount_value: number; item_discount_amount: number; discount_type: string } | null> = {};
        products.forEach(p => {
            const d = getApplicableDiscount(discounts, p.id, 1, p.category_id, p.price);
            map[p.id] = d ? { ...computeItemDiscount(d, p.price, 1), discount_type: d.discount_type } : null;
        });
        return map;
    }, [products, discounts]);

    useEffect(() => {
        if (selectedWarehouse) {
            setLoading(true);
            const params = new URLSearchParams({ warehouse_id: selectedWarehouse });
            if (selectedCategory && selectedCategory !== 'all') {
                params.append('category_id', selectedCategory);
            }
            fetch(`${route('pos.products')}?${params}`)
                .then(response => response.json())
                .then(data => setProducts(data))
                .catch(error => console.error('Error:', error))
                .finally(() => setLoading(false));
        }
    }, [selectedWarehouse, selectedCategory]);

    // Clear cart only when warehouse changes
    useEffect(() => {
        setCart([]);
        setKotApplied(false);
    }, [selectedWarehouse]);

    // Billing a dine-in order: put its lines in the cart once the menu is loaded. Dishes that cannot be sold right now
    // (no stock for them or their ingredients) are listed so the cashier sees what is missing.
    const [kotApplied, setKotApplied] = useState(false);
    const [kotMissing, setKotMissing] = useState<string[]>([]);
    useEffect(() => {
        if (!kitchenOrder || kotApplied || loading || products.length === 0) return;
        const lines: CartItem[] = [];
        const missing: number[] = [];
        kitchenOrder.items.forEach(line => {
            const p = products.find(x => x.id === line.id);
            if (!p) { missing.push(line.id); return; }
            const qty = Math.min(line.quantity, p.stock);
            if (qty < line.quantity) missing.push(line.id);
            const d = getApplicableDiscount(discounts, p.id, qty, p.category_id, p.price);
            lines.push({ ...p, quantity: qty, ...computeItemDiscount(d, p.price, qty) });
        });
        setCart(lines);
        setKotMissing(missing.map(id => String(id)));
        setKotApplied(true);
    }, [kitchenOrder, kotApplied, loading, products]);
    // The waiter changed the order while the bill was open: fill the cart again and let the cashier check the new total.
    const kotKey = useRef(kitchenOrder?.key);
    useEffect(() => {
        if (!kitchenOrder || kotKey.current === kitchenOrder.key) return;
        kotKey.current = kitchenOrder.key;
        setKotApplied(false);
        setShowPaymentModal(false);
    }, [kitchenOrder?.key]);

    const handleSkuInput = (value: string) => {
        setSkuInput(value);
        if (value.trim() && selectedWarehouse) {
            const matchedProduct = products.find(product => product.sku === value);
            if (matchedProduct) {
                addToCart(matchedProduct);
                setSkuInput('');
            }
        }
    };

    const addToCart = (product: Product) => {
        setCart(prev => {
            const prevExisting = prev.find(item => item.id === product.id);
            if (prevExisting) {
                const newQty = Math.min(prevExisting.quantity + 1, product.stock);
                const d = getApplicableDiscount(discounts, product.id, newQty, product.category_id, product.price);
                return prev.map(item =>
                    item.id === product.id
                        ? { ...item, quantity: newQty, ...computeItemDiscount(d, product.price, newQty, item.manual_discount || 0) }
                        : item
                );
            }
            const d = getApplicableDiscount(discounts, product.id, 1, product.category_id, product.price);
            return [...prev, { ...product, quantity: 1, ...computeItemDiscount(d, product.price, 1) }];
        });
    };

    const updateQuantity = (id: number, quantity: number) => {
        if (quantity <= 0) {
            setCart(prev => prev.filter(item => item.id !== id));
            return;
        }
        setCart(prev => prev.map(item => {
            if (item.id !== id) return item;
            const d = getApplicableDiscount(discounts, id, quantity, item.category_id, item.price);
            return { ...item, quantity, ...computeItemDiscount(d, item.price, quantity, item.manual_discount || 0) };
        }));
    };

    const canGiveManualDiscount = !!auth?.user?.permissions?.includes('apply-pos-manual-discount');

    const updateManualDiscount = (id: number, value: string) => {
        const typed = Math.max(0, parseFloat(value) || 0);
        setCart(prev => prev.map(item => {
            if (item.id !== id) return item;
            const manual = Math.min(Math.round(typed * 100) / 100, item.price * item.quantity);
            const d = getApplicableDiscount(discounts, id, item.quantity, item.category_id, item.price);
            return { ...item, manual_discount: manual, ...computeItemDiscount(d, item.price, item.quantity, manual) };
        }));
    };

    const getSubtotal = () => cart.reduce((sum, item) => sum + (item.price * item.quantity), 0);
    
    const getTaxAmount = () => {
        let totalTax = 0;
        cart.forEach(item => {
            const itemSubtotal = item.price * item.quantity;
            const discountedSubtotal = itemSubtotal - (item.item_discount_amount || 0);
            if (item.taxes && item.taxes.length > 0) {
                item.taxes.forEach(tax => {
                    totalTax += (discountedSubtotal * tax.rate) / 100;
                });
            }
        });
        return totalTax;
    };

    const getTotalDiscount = () => {
        return cart.reduce((sum, item) => sum + (item.item_discount_amount || 0), 0);
    };

    const getTaxBreakdown = () => {
        const taxBreakdown: { [key: string]: { name: string; amount: number } } = {};
        cart.forEach(item => {
            const itemSubtotal = item.price * item.quantity;
            const discountedSubtotal = itemSubtotal - (item.item_discount_amount || 0);
            if (item.taxes && item.taxes.length > 0) {
                item.taxes.forEach(tax => {
                    const taxAmount = (discountedSubtotal * tax.rate) / 100;
                    const taxKey = `${tax.name}_${tax.rate}`;
                    if (taxBreakdown[taxKey]) {
                        taxBreakdown[taxKey].amount += taxAmount;
                    } else {
                        taxBreakdown[taxKey] = {
                            name: `${tax.name} (${tax.rate}%)`,
                            amount: taxAmount
                        };
                    }
                });
            }
        });
        return Object.values(taxBreakdown);
    };
    
    const getTotal = () => {
        let total = 0;
        cart.forEach(item => {
            const itemSubtotal = item.price * item.quantity;
            const discountedSubtotal = itemSubtotal - (item.item_discount_amount || 0);
            let itemTax = 0;
            if (item.taxes && item.taxes.length > 0) {
                item.taxes.forEach(tax => {
                    itemTax += (discountedSubtotal * tax.rate) / 100;
                });
            }
            total += discountedSubtotal + itemTax;
        });
        return total;
    };

    const [processing, setProcessing] = useState(false);
    const [showPaymentModal, setShowPaymentModal] = useState(false);
    const [showReceiptModal, setShowReceiptModal] = useState(false);
    const [completedSale, setCompletedSale] = useState<any>(null);
    const [paidAmount, setPaidAmount] = useState('0');
    const [paymentMethod, setPaymentMethod] = useState('cash');
    const [nextPosNumber, setNextPosNumber] = useState('');


    useEffect(() => {
        // Fetch next POS number from backend
        fetch(route('pos.pos-number'))
            .then(response => response.json())
            .then(data => setNextPosNumber(data.pos_number))
            .catch(error => {
                // Fallback to generated number
                const randomCount = Math.floor(Math.random() * 100) + 1;
                setNextPosNumber('#POS' + String(randomCount).padStart(5, '0'));
            });
    }, []);

    const handlePayment = () => {
        // Prevent multiple clicks
        if (processing) return;
        setProcessing(true);


        // Get fresh POS number before processing
        fetch(route('pos.pos-number'))
            .then(response => response.json())
            .then(data => {
                const freshPosNumber = data.pos_number;
                setNextPosNumber(freshPosNumber);

                const selectedCounterData = counters.find(c => c.id.toString() === selectedCounter);
                const formData = {
                    customer_id: selectedCustomer || null,
                    warehouse_id: selectedWarehouse,
                    billing_counter_id: selectedCounter,
                    bank_account_id: selectedCounterData?.bank_account_id || null,
                    items: cart.map(item => ({
                        id: item.id,
                        quantity: item.quantity,
                        price: item.price,
                        item_discount_value: item.item_discount_value || 0,
                        item_discount_amount: item.item_discount_amount || 0,
                        manual_discount: canGiveManualDiscount ? (item.manual_discount || 0) : 0,
                    })),
                    discount: 0,
                    tax_amount: getTaxAmount(),
                    payment_method: paymentMethod,
                    paid_amount: parseFloat(paidAmount || '0'),
                    pos_number: freshPosNumber,
                    kitchen_order_id: kitchenOrder?.id ?? null,
                    kitchen_order_key: kitchenOrder?.key ?? null,
                };

                setProcessing(true);

                router.post(route('pos.store'), formData, {
                onSuccess: (response: any) => {
                setProcessing(false);
                setCompletedSale({
                    pos_number: response.props?.pos_number || nextPosNumber,
                    items: cart,
                    subtotal: getSubtotal(),
                    tax: getTaxAmount(),
                    discount: 0,
                    total: getTotal(),
                    customer: selectedCustomer ? customers.find(c => c.id.toString() === selectedCustomer) : null,
                    warehouse: warehouses.find(w => w.id.toString() === selectedWarehouse),
                    payment_method: paymentMethod,
                    paid_amount: parseFloat(paidAmount || '0')
                });
                // Close payment modal first, then show receipt
                setShowPaymentModal(false);
                setTimeout(() => {
                    setShowReceiptModal(true);
                }, 100);
            },
            onError: (errors) => {
                setProcessing(false);
                // Nothing was saved: say why and keep the payment window open so the cashier can try again.
                const reason = errors.pos || Object.values(errors)[0];
                toast.error(reason || t('The sale could not be saved. Please try again.'));
            },
                    preserveState: true,
                    preserveScroll: true
                });
            })
            .catch(error => {
                console.error('Error fetching fresh POS number:', error);
                setProcessing(false);
            });
    };

    const refreshProducts = () => {
        if (!selectedWarehouse) return;
        const params = new URLSearchParams({ warehouse_id: selectedWarehouse });
        if (selectedCategory && selectedCategory !== 'all') {
            params.append('category_id', selectedCategory);
        }
        fetch(`${route('pos.products')}?${params}`)
            .then(response => response.json())
            .then(data => setProducts(data))
            .catch(error => console.error('Error refreshing products:', error));
    };

    const handlePaymentComplete = () => {
        setShowReceiptModal(false);
        setCart([]);
        setSelectedCustomer('');
        setSelectedCounter('');
        setCompletedSale(null);
        setActiveMobileTab('products');
        refreshProducts();
        fetch(route('pos.pos-number'))
            .then(response => response.json())
            .then(data => setNextPosNumber(data.pos_number))
            .catch(error => console.error('Error fetching new POS number:', error));
    };

    const filteredProducts = products.filter(product =>
        product.name.toLowerCase().includes(searchTerm.toLowerCase()) ||
        product.sku.toLowerCase().includes(searchTerm.toLowerCase())
    );

    return (
        <>
            <Head title={t('POS')} />

            <div className="h-screen h-[100dvh] bg-gray-50 dark:bg-black flex flex-col overflow-hidden">
                {/* Mobile Header Bar - Visible on mobile (< md) */}
                <div className="md:hidden flex items-center justify-between px-3 py-2 bg-white dark:bg-gray-900 border-b dark:border-gray-800 gap-2 flex-shrink-0 z-10">
                    <TooltipProvider>
                        <Tooltip>
                            <TooltipTrigger asChild>
                                <Link href={route('pos.index')}>
                                    <Button variant="outline" size="sm" className="h-9 w-9 p-0 flex-shrink-0">
                                        <Home className="h-4 w-4" />
                                    </Button>
                                </Link>
                            </TooltipTrigger>
                            <TooltipContent><p>{t('Home')}</p></TooltipContent>
                        </Tooltip>
                    </TooltipProvider>

                    <div className="flex-1 flex bg-gray-100 dark:bg-gray-800 p-1 rounded-lg">
                        <button
                            type="button"
                            onClick={() => setActiveMobileTab('products')}
                            className={`flex-1 flex items-center justify-center gap-1.5 py-1.5 px-3 rounded-md text-xs font-semibold transition-all ${
                                activeMobileTab === 'products'
                                    ? 'bg-white dark:bg-gray-950 text-gray-900 dark:text-gray-100 shadow-sm'
                                    : 'text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-200'
                            }`}
                        >
                            <Package className="h-3.5 w-3.5" />
                            <span>{t('Products')}</span>
                            <Badge variant="secondary" className="text-[10px] px-1.5 py-0 h-4 min-w-[16px] flex items-center justify-center">
                                {filteredProducts.length}
                            </Badge>
                        </button>
                        <button
                            type="button"
                            onClick={() => setActiveMobileTab('cart')}
                            className={`flex-1 flex items-center justify-center gap-1.5 py-1.5 px-3 rounded-md text-xs font-semibold transition-all ${
                                activeMobileTab === 'cart'
                                    ? 'bg-white dark:bg-gray-950 text-gray-900 dark:text-gray-100 shadow-sm'
                                    : 'text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-200'
                            }`}
                        >
                            <ShoppingCart className="h-3.5 w-3.5" />
                            <span>{t('Cart')}</span>
                            {cart.length > 0 && (
                                <Badge className="text-[10px] px-1.5 py-0 h-4 min-w-[16px] flex items-center justify-center bg-primary text-primary-foreground">
                                    {cart.reduce((sum, item) => sum + item.quantity, 0)}
                                </Badge>
                            )}
                        </button>
                    </div>
                </div>

                {/* Main Content Panels Container */}
                <div className="flex flex-col md:flex-row flex-1 overflow-hidden p-2 sm:p-3 lg:p-4 gap-2 sm:gap-3 lg:gap-4 min-h-0">
                    {/* Products Section Card */}
                    <Card className={`flex-1 flex flex-col min-w-0 order-1 dark:bg-black dark:border-gray-800 ${activeMobileTab === 'products' ? 'flex' : 'hidden md:flex'}`}>
                        <CardContent className="p-2 sm:p-4 lg:p-6 flex flex-col h-full overflow-hidden dark:bg-black">
                            {/* Controls */}
                            <div className="mb-3 sm:mb-4 lg:mb-6 space-y-2 sm:space-y-3 flex-shrink-0">
                                <div className="flex flex-wrap items-center gap-2">
                                    {/* Desktop / Tablet Home Button */}
                                    <TooltipProvider>
                                        <Tooltip>
                                            <TooltipTrigger asChild>
                                                <Link href={route('pos.index')} className="hidden md:inline-flex">
                                                    <Button variant="outline" className="h-10 w-10 p-0 flex-shrink-0">
                                                        <Home className="h-4 w-4" />
                                                    </Button>
                                                </Link>
                                            </TooltipTrigger>
                                            <TooltipContent><p>{t('Home')}</p></TooltipContent>
                                        </Tooltip>
                                    </TooltipProvider>

                                    {/* Search Input */}
                                    <div className="relative flex-1 min-w-[160px] sm:min-w-[180px]">
                                        <Search className="absolute left-3 rtl:left-auto rtl:right-3 top-1/2 -translate-y-1/2 h-4 w-4 text-gray-400 dark:text-gray-600 pointer-events-none" />
                                        <Input
                                            placeholder={t('Search products...')}
                                            value={searchTerm}
                                            onChange={(e) => setSearchTerm(e.target.value)}
                                            className="pl-9 pr-3 rtl:pl-3 rtl:pr-9 h-10 w-full text-sm"
                                        />
                                    </div>

                                    {/* Customer Select */}
                                    <div className="w-full sm:w-auto sm:flex-1 sm:min-w-[150px] xl:max-w-[220px]">
                                        <Select value={selectedCustomer} onValueChange={setSelectedCustomer}>
                                            <SelectTrigger className="h-10 w-full text-sm">
                                                <SelectValue placeholder={t('Walk-in Customer')} />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {customers.map(customer => (
                                                    <SelectItem key={customer.id} value={customer.id.toString()}>
                                                        {customer.name}{customer.email && !customer.email.endsWith('@import.local') ? ` - ${customer.email}` : ''}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </div>

                                    {/* Warehouse Select */}
                                    <div className="w-full sm:w-auto sm:flex-1 sm:min-w-[160px] xl:max-w-[240px]">
                                        <Select value={selectedWarehouse} onValueChange={(value) => {
                                            setSelectedWarehouse(value);
                                            sessionStorage.setItem('pos_selected_warehouse', value);
                                        }}>
                                            <SelectTrigger className="h-10 w-full text-sm">
                                                <SelectValue placeholder={t('Select Warehouse')} />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {warehouses.map(warehouse => (
                                                    <SelectItem key={warehouse.id} value={warehouse.id.toString()}>
                                                        {warehouse.name} - {warehouse.address}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </div>

                                    {/* Barcode / SKU Input */}
                                    <TooltipProvider>
                                        <Tooltip>
                                            <TooltipTrigger asChild>
                                                <div className="relative w-full sm:w-auto sm:flex-1 sm:min-w-[140px] xl:max-w-[200px]">
                                                    <Barcode className="absolute left-3 rtl:left-auto rtl:right-3 top-1/2 -translate-y-1/2 h-4 w-4 text-gray-400 dark:text-gray-600 pointer-events-none" />
                                                    <Input
                                                        placeholder={t('Add To Cart by SKU')}
                                                        className="pl-9 pr-3 rtl:pl-3 rtl:pr-9 h-10 w-full text-sm"
                                                        value={skuInput}
                                                        onChange={(e) => handleSkuInput(e.target.value)}
                                                    />
                                                </div>
                                            </TooltipTrigger>
                                            <TooltipContent>
                                                <p>{t('Enter SKU to add product to cart.')}</p>
                                            </TooltipContent>
                                        </Tooltip>
                                    </TooltipProvider>
                                </div>

                                {/* Category Filter Pills */}
                                <div className="flex items-center gap-1.5 sm:gap-2 overflow-x-auto pb-1 max-h-[72px] scrollbar-thin scrollbar-thumb-gray-300 dark:scrollbar-thumb-gray-700 scrollbar-track-gray-100 dark:scrollbar-track-gray-900 hover:scrollbar-thumb-gray-400 dark:hover:scrollbar-thumb-gray-600">
                                    <button
                                        type="button"
                                        onClick={() => setSelectedCategory('all')}
                                        className={`flex-shrink-0 px-3 py-1.5 rounded-full text-xs sm:text-sm font-medium transition-all ${
                                            selectedCategory === 'all'
                                                ? 'bg-primary text-primary-foreground shadow-sm'
                                                : 'bg-gray-100 dark:bg-gray-950 text-gray-600 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-800'
                                        }`}
                                    >
                                        {t('All')}
                                    </button>
                                    {categories.map(category => (
                                        <button
                                            type="button"
                                            key={category.id}
                                            onClick={() => setSelectedCategory(category.id.toString())}
                                            className={`flex-shrink-0 px-3 py-1.5 rounded-full text-xs sm:text-sm font-medium transition-all ${
                                                selectedCategory === category.id.toString()
                                                    ? 'bg-primary text-primary-foreground shadow-sm'
                                                    : 'bg-gray-100 dark:bg-gray-950 text-gray-600 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-800'
                                            }`}
                                        >
                                            {category.name}
                                        </button>
                                    ))}
                                </div>
                            </div>

                        {/* Products Grid */}
                        <div className="flex-1 overflow-y-auto min-h-0">
                        {loading ? (
                            <div className="flex flex-col items-center justify-center py-16 gap-3">
                                <div className="animate-spin rounded-full h-10 w-10 border-2 border-gray-200 dark:border-gray-700 border-t-primary"></div>
                                <p className="text-sm text-gray-400 dark:text-gray-500">{t('Loading products...')}</p>
                            </div>
                        ) : filteredProducts.length > 0 ? (
                            <div className="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5 2xl:grid-cols-6 gap-2 sm:gap-2.5 p-0.5">
                                {filteredProducts.map(product => {
                                    const cartItem = cart.find(i => i.id === product.id);
                                    const disc = productDiscounts[product.id];
                                    const discountedPrice = disc ? product.price - disc.item_discount_amount : null;
                                    const availableStock = product.stock - (cartItem?.quantity ?? 0);
                                    const isOutOfStock = availableStock <= 0;

                                    return (
                                        <div
                                            key={product.id}
                                            className={`group relative bg-white dark:bg-gray-900 rounded-lg border transition-all duration-150 overflow-hidden select-none
                                                ${isOutOfStock
                                                    ? 'border-gray-100 dark:border-gray-700 opacity-60 cursor-not-allowed'
                                                    : 'border-gray-100 dark:border-gray-700 cursor-pointer hover:border-primary/40 dark:hover:border-primary/60 hover:shadow-md dark:hover:shadow-lg dark:hover:shadow-primary/20 active:scale-95'
                                                }`}
                                            onClick={() => !isOutOfStock && addToCart(product)}
                                        >
                                            {/* Image */}
                                            <div className="relative aspect-square bg-gradient-to-br from-gray-50 to-gray-100 dark:from-gray-900 dark:to-gray-800">
                                                {product.image && !imageErrors[product.id] ? (
                                                    <img
                                                        src={getImagePath(product.image)}
                                                        alt={product.name}
                                                        className="w-full h-full object-cover"
                                                        onError={() => setImageErrors(prev => ({ ...prev, [product.id]: true }))}
                                                    />
                                                ) : (
                                                    <div className="w-full h-full flex items-center justify-center">
                                                        <Image className="w-7 h-7 text-gray-200 dark:text-gray-700" />
                                                    </div>
                                                )}

                                                {/* Discount ribbon */}
                                                {disc && (
                                                    <div className="absolute top-0 left-0 rtl:left-auto rtl:right-0">
                                                        <div className="bg-red-500 text-white text-[10px] font-bold px-1.5 py-0.5 rounded-br-md rtl:rounded-br-none rtl:rounded-bl-md leading-tight">
                                                            {disc.discount_type === 'percentage'
                                                                ? `${disc.item_discount_value}% OFF`
                                                                : `-${formatCurrency(disc.item_discount_amount)}`}
                                                        </div>
                                                    </div>
                                                )}

                                                {/* In-cart quantity badge */}
                                                {cartItem && (
                                                    <div className="absolute top-1 right-1 rtl:right-auto rtl:left-1 bg-primary text-primary-foreground text-[10px] font-bold min-w-[18px] h-[18px] rounded-full flex items-center justify-center px-1 shadow-md">
                                                        {cartItem.quantity}
                                                    </div>
                                                )}

                                                {/* Out of stock overlay */}
                                                {isOutOfStock && (
                                                    <div className="absolute inset-0 bg-white/70 dark:bg-black/80 flex items-center justify-center">
                                                        <span className="text-[10px] font-semibold text-red-500 bg-white dark:bg-gray-900 border border-red-200 dark:border-red-900 px-1.5 py-0.5 rounded-full">
                                                            {t('Out of Stock')}
                                                        </span>
                                                    </div>
                                                )}

                                                {/* Add to cart hover button */}
                                                {!isOutOfStock && (
                                                    <div className="absolute bottom-1 right-1 rtl:right-auto rtl:left-1 opacity-0 group-hover:opacity-100 transition-opacity">
                                                        <div className="bg-primary text-primary-foreground rounded-full w-6 h-6 flex items-center justify-center shadow-md">
                                                            <Plus className="w-3 h-3" />
                                                        </div>
                                                    </div>
                                                )}
                                            </div>

                                            {/* Info */}
                                            <div className="p-2 sm:p-2.5">
                                                <p className="font-medium text-gray-900 dark:text-gray-100 text-xs sm:text-sm truncate leading-snug" title={product.name}>{product.name}</p>
                                                <p className="text-[10px] sm:text-xs text-gray-400 dark:text-gray-500 truncate leading-tight mt-0.5">{product.sku}</p>
                                                <div className="flex items-center justify-between mt-1.5 gap-1">
                                                    <div className="min-w-0">
                                                        {discountedPrice !== null ? (
                                                            <>
                                                                <p className="text-[10px] text-gray-400 dark:text-gray-500 line-through leading-none">{formatCurrency(product.price)}</p>
                                                                <p className="text-xs sm:text-sm font-bold text-green-600 dark:text-green-400 leading-tight">{formatCurrency(discountedPrice)}</p>
                                                            </>
                                                        ) : (
                                                            <p className="text-xs sm:text-sm font-bold text-green-600 dark:text-green-400 leading-tight">{formatCurrency(product.price)}</p>
                                                        )}
                                                    </div>
                                                    <span className={`flex-shrink-0 text-[10px] sm:text-xs font-medium px-1.5 py-0.5 rounded-full ${
                                                        availableStock > 10
                                                            ? 'bg-green-50 dark:bg-green-950 text-green-600 dark:text-green-400'
                                                            : availableStock > 0
                                                                ? 'bg-orange-50 dark:bg-orange-950 text-orange-500 dark:text-orange-400'
                                                                : 'bg-red-50 dark:bg-red-950 text-red-500 dark:text-red-400'
                                                    }`}>
                                                        {Math.floor(availableStock)}
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        ) : (
                            <div className="flex flex-col items-center justify-center py-16 gap-3">
                                <div className="w-16 h-16 bg-gray-100 dark:bg-gray-950 rounded-full flex items-center justify-center">
                                    <Package className="h-8 w-8 text-gray-300 dark:text-gray-600" />
                                </div>
                                <p className="text-gray-400 dark:text-gray-500 text-sm">{t('No products available')}</p>
                            </div>
                        )}
                        </div>
                        </CardContent>
                    </Card>

                    {/* Cart Sidebar Card */}
                    <Card className={`w-full md:w-72 lg:w-80 xl:w-96 flex-col flex-shrink-0 min-h-0 order-2 dark:bg-black dark:border-gray-700 ${
                        activeMobileTab === 'cart' ? 'flex flex-1' : 'hidden md:flex'
                    }`}>
                        <CardContent className="p-3 sm:p-4 border-b dark:border-gray-700 flex-shrink-0 dark:bg-black">
                            <div>
                                <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1.5">{t('Billing Counter')} <span className="text-red-500">*</span></label>
                                <Select value={selectedCounter} onValueChange={(value) => {
                                    setSelectedCounter(value);
                                    sessionStorage.setItem('pos_selected_counter', value);
                                }} required>
                                    <SelectTrigger className="h-10 text-sm">
                                        <SelectValue placeholder={t('Select Billing Counter')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {counters.map(counter => (
                                            <SelectItem key={counter.id} value={counter.id.toString()}>
                                                {counter.name} ({counter.code})
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                {auth?.user?.permissions?.includes('create-pos-billing-counters') && (
                                    <p className="text-xs text-gray-500 dark:text-gray-400 mt-1">
                                        {t('Create billing counter here.')} <button type="button" onClick={() => router.get(route('pos.billing-counters'))} className="text-blue-600 hover:text-blue-700 dark:text-blue-400 dark:hover:text-blue-300 hover:underline">{t('Create billing counter')}</button>
                                    </p>
                                )}
                            </div>
                            <div className="flex items-center justify-between mt-3">
                                <h3 className="text-base sm:text-lg font-bold text-gray-800 dark:text-gray-200 flex items-center">
                                    <ShoppingCart className="h-5 w-5 mr-2 rtl:mr-0 rtl:ml-2 text-gray-600 dark:text-gray-400" />
                                    {t('Shopping Cart')}
                                </h3>
                                <div className="flex items-center gap-2">
                                    <Badge variant="secondary">
                                        {cart.length}
                                    </Badge>
                                    {cart.length > 0 && (
                                        <button
                                            type="button"
                                            onClick={() => setCart([])}
                                            title={t('Clear Cart')}
                                            className="p-1 text-red-500 hover:text-red-700 dark:hover:text-red-400 hover:bg-red-50 dark:hover:bg-red-950/30 rounded"
                                        >
                                            <X className="h-4 w-4" />
                                        </button>
                                    )}
                                </div>
                            </div>
                        </CardContent>

                        <CardContent className="flex-1 overflow-auto p-2 sm:p-3 xl:p-4 min-h-0 dark:bg-black">
                            {kitchenOrder && (
                                <div className="mb-3 rounded-lg border border-amber-300 bg-amber-50 p-2 text-xs text-amber-900 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-100">
                                    {t('Billing dine-in order')} {kitchenOrder.number}{kitchenOrder.table ? ` · ${kitchenOrder.table}` : ''}
                                    {kotMissing.length > 0 && <div className="mt-1 font-medium">{t('Some items could not be added (not in stock in this warehouse). Check the cart before charging.')}</div>}
                                </div>
                            )}
                            {cart.length === 0 ? (
                                <div className="text-center py-10 sm:py-12">
                                    <div className="bg-gray-100 dark:bg-gray-950 rounded-full w-16 h-16 sm:w-20 sm:h-20 flex items-center justify-center mx-auto mb-3 sm:mb-4">
                                        <ShoppingCart className="h-8 w-8 sm:h-10 sm:w-10 text-gray-400 dark:text-gray-600" />
                                    </div>
                                    <h3 className="text-base sm:text-lg font-medium text-gray-600 dark:text-gray-400 mb-1.5">{t('Your cart is empty')}</h3>
                                    <p className="text-xs sm:text-sm text-gray-500 dark:text-gray-500 mb-4">{t('Add products to get started')}</p>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        className="md:hidden"
                                        onClick={() => setActiveMobileTab('products')}
                                    >
                                        {t('Browse Products')}
                                    </Button>
                                </div>
                            ) : (
                                <div className="space-y-3">
                                    {cart.map(item => {
                                        const itemTotal = item.price * item.quantity;
                                        const discountAmount = item.item_discount_amount || 0;
                                        const finalAmount = itemTotal - discountAmount;
                                        return (
                                        <div key={item.id} className="bg-gray-50 dark:bg-gray-950 rounded-lg p-3 sm:p-3.5 border border-gray-200 dark:border-gray-700 hover:shadow-md dark:hover:shadow-lg dark:hover:shadow-primary/10 dark:hover:bg-gray-900/50 transition-shadow">
                                            <div className="flex items-center gap-2.5 sm:gap-3 mb-2.5">
                                                <div className="w-10 h-10 bg-gray-100 dark:bg-gray-900 rounded flex items-center justify-center flex-shrink-0 overflow-hidden">
                                                    {item.image && !imageErrors[item.id] ? (
                                                        <img
                                                            src={getImagePath(item.image)}
                                                            alt={item.name}
                                                            className="w-full h-full object-cover"
                                                            onError={() => setImageErrors(prev => ({ ...prev, [item.id]: true }))}
                                                        />
                                                    ) : (
                                                        <Image className="w-4 h-4 text-gray-400 dark:text-gray-600" />
                                                    )}
                                                </div>
                                                <div className="flex-1 min-w-0">
                                                    <h4 className="font-semibold text-gray-900 dark:text-gray-100 text-xs sm:text-sm truncate" title={item.name}>{item.name}</h4>
                                                    <p className="text-xs font-medium text-green-600 dark:text-green-400">{formatCurrency(item.price)} {t('each')}</p>
                                                </div>
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() => updateQuantity(item.id, 0)}
                                                    className="text-red-500 hover:text-red-700 hover:bg-red-50 dark:hover:text-red-400 dark:hover:bg-red-950/30 p-1.5 h-8 w-8 flex-shrink-0"
                                                >
                                                    <Trash2 className="h-4 w-4" />
                                                </Button>
                                            </div>
                                            {/* Price Breakdown - Always show */}
                                            <div className="mb-2.5 space-y-1 text-xs bg-gray-100 dark:bg-gray-900 p-2 rounded">
                                                <div className="flex justify-between text-gray-600 dark:text-gray-400">
                                                    <span>{t('Price')}:</span>
                                                    <span>{formatCurrency(itemTotal)}</span>
                                                </div>
                                                {discountAmount > 0 && (
                                                    <div className="flex justify-between text-green-600 dark:text-green-400">
                                                        <span>{t('Discount')}:</span>
                                                        <span>-{formatCurrency(discountAmount)}</span>
                                                    </div>
                                                )}
                                                {canGiveManualDiscount && (
                                                    <div className="flex items-center justify-between gap-2 pt-1">
                                                        <label htmlFor={`manual-discount-${item.id}`} className="text-gray-600 dark:text-gray-400">{t('Manual discount')}:</label>
                                                        <Input
                                                            id={`manual-discount-${item.id}`}
                                                            type="number"
                                                            min="0"
                                                            step="0.01"
                                                            inputMode="decimal"
                                                            value={item.manual_discount ? String(item.manual_discount) : ''}
                                                            placeholder="0.00"
                                                            onChange={(e) => updateManualDiscount(item.id, e.target.value)}
                                                            className="h-7 w-24 text-right text-xs"
                                                        />
                                                    </div>
                                                )}
                                            </div>
                                            <div className="flex items-center justify-between gap-2">
                                                <div className="flex items-center gap-1.5 sm:gap-2">
                                                    <Button
                                                        variant="outline"
                                                        size="sm"
                                                        onClick={() => updateQuantity(item.id, item.quantity - 1)}
                                                        className="h-7 w-7 sm:h-8 sm:w-8 p-0 border-gray-300 dark:border-gray-700 hover:bg-gray-100 dark:hover:bg-gray-900 touch-manipulation"
                                                    >
                                                        <Minus className="h-3 w-3" />
                                                    </Button>
                                                    <span className="w-7 sm:w-8 text-center font-semibold text-xs sm:text-sm">{item.quantity}</span>
                                                    <Button
                                                        variant="outline"
                                                        size="sm"
                                                        onClick={() => updateQuantity(item.id, item.quantity + 1)}
                                                        className="h-7 w-7 sm:h-8 sm:w-8 p-0 border-gray-300 dark:border-gray-700 hover:bg-gray-100 dark:hover:bg-gray-900 touch-manipulation"
                                                        disabled={item.quantity >= item.stock}
                                                    >
                                                        <Plus className="h-3 w-3" />
                                                    </Button>
                                                </div>
                                                <div className="text-right rtl:text-left">
                                                    <div className="text-base sm:text-lg font-bold text-gray-900 dark:text-gray-100">
                                                        {formatCurrency(finalAmount)}
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    )})}
                                </div>
                            )}
                        </CardContent>

                        {cart.length > 0 && (
                            <CardContent className="p-3 sm:p-4 border-t dark:border-gray-700 flex-shrink-0 dark:bg-black">
                                <div className="space-y-2">
                                    <div className="flex justify-between items-center py-0.5">
                                        <span className="text-xs text-gray-600 dark:text-gray-400">{t('Subtotal')}</span>
                                        <span className="text-xs font-medium text-gray-900 dark:text-gray-100">
                                            {formatCurrency(getSubtotal())}
                                        </span>
                                    </div>
                                    {getTotalDiscount() > 0 && (
                                        <div className="flex justify-between items-center py-0.5">
                                            <span className="text-xs text-green-600 dark:text-green-400">{t('Total Discount')}</span>
                                            <span className="text-xs font-medium text-green-600 dark:text-green-400">
                                                -{formatCurrency(getTotalDiscount())}
                                            </span>
                                        </div>
                                    )}
                                    {getTaxBreakdown().length > 0 ? (
                                        getTaxBreakdown().map((tax, index) => (
                                            <div key={index} className="flex justify-between items-center py-0.5">
                                                <span className="text-xs text-gray-600 dark:text-gray-400">{tax.name}</span>
                                                <span className="text-xs font-medium text-gray-900 dark:text-gray-100">
                                                    {formatCurrency(tax.amount)}
                                                </span>
                                            </div>
                                        ))
                                    ) : (
                                        <div className="flex justify-between items-center py-0.5">
                                            <span className="text-xs text-gray-600 dark:text-gray-400">{t('Tax')}</span>
                                            <span className="text-xs font-medium text-gray-900 dark:text-gray-100">
                                                {formatCurrency(getTaxAmount())}
                                            </span>
                                        </div>
                                    )}
                                    <div className="flex justify-between items-center py-1.5 border-t border-gray-200 dark:border-gray-700">
                                        <span className="text-base sm:text-lg font-bold text-gray-900 dark:text-gray-100">{t('Total')}</span>
                                        <span className="text-lg sm:text-xl font-bold text-green-600 dark:text-green-400">
                                            {formatCurrency(getTotal())}
                                        </span>
                                    </div>
                                    <Button
                                        className="w-full h-11 text-sm font-semibold bg-primary hover:bg-primary/90 flex items-center justify-center gap-2"
                                        onClick={() => {
                                            setPaidAmount(getTotal().toString());
                                            setShowPaymentModal(true);
                                        }}
                                        disabled={cart.length === 0 || !selectedWarehouse || !selectedCounter}
                                    >
                                        <CreditCard className="h-4 w-4" />
                                        <span>{t('Checkout')}</span>
                                    </Button>
                                </div>
                            </CardContent>
                        )}
                    </Card>
                </div>

                {/* Mobile floating quick cart bar when viewing products */}
                {cart.length > 0 && activeMobileTab === 'products' && (
                    <div className="md:hidden mt-2 p-2.5 bg-primary text-primary-foreground rounded-lg shadow-lg flex items-center justify-between flex-shrink-0 animate-in fade-in slide-in-from-bottom duration-200">
                        <div className="flex items-center gap-2 min-w-0">
                            <Badge variant="secondary" className="bg-white/20 text-white hover:bg-white/30 text-xs">
                                {cart.reduce((sum, item) => sum + item.quantity, 0)} {t('items')}
                            </Badge>
                            <span className="font-bold text-sm truncate">
                                {formatCurrency(getTotal())}
                            </span>
                        </div>
                        <Button
                            size="sm"
                            variant="secondary"
                            className="h-8 px-3 text-xs font-semibold bg-white text-gray-900 hover:bg-gray-100 flex items-center gap-1.5"
                            onClick={() => setActiveMobileTab('cart')}
                        >
                            <ShoppingCart className="h-3.5 w-3.5" />
                            <span>{t('View Cart')}</span>
                        </Button>
                    </div>
                )}
            </div>

            {/* Payment Modal */}
            <Dialog open={showPaymentModal} onOpenChange={(open) => !processing && setShowPaymentModal(open)}>
                <DialogContent className="max-w-[95vw] sm:max-w-2xl max-h-[90vh] overflow-y-auto backdrop-blur-none dark:bg-black dark:border-gray-700">
                    <DialogHeader className="pb-3 sm:pb-4 border-b dark:border-gray-700">
                        <div className="flex items-center gap-2.5 sm:gap-3">
                            <div>
                                <DialogTitle className="text-lg sm:text-xl font-semibold">{t('Process Payment')}</DialogTitle>
                            </div>
                        </div>
                    </DialogHeader>

                    <div className="overflow-y-auto flex-1 p-3 sm:p-4 dark:bg-black">
                        {/* Header Info */}
                        <div className="flex flex-col sm:flex-row justify-between gap-3 sm:gap-4 mb-5 sm:mb-6">
                            {/* Left Side - POS Details */}
                            <div className="space-y-1.5 sm:space-y-2 text-xs sm:text-sm text-left rtl:text-right">
                                <div>
                                    <span className="font-medium">{t('POS Number')}: </span>
                                    <span>{nextPosNumber}</span>
                                </div>
                                <div>
                                    <span className="font-medium">{t('Date')}: </span>
                                    <span>{formatDate(new Date())}</span>
                                </div>
                                <div>
                                    <span className="font-medium">{t('Customer')}: </span>
                                    <span>{selectedCustomer ? customers.find(c => c.id.toString() === selectedCustomer)?.name : t('Walk-in Customer')}</span>
                                </div>
                                <div>
                                    <span className="font-medium">{t('Warehouse')}: </span>
                                    <span>{warehouses.find(w => w.id.toString() === selectedWarehouse)?.name}</span>
                                </div>
                            </div>

                            {/* Right Side - Company Details */}
                            <div className="text-left sm:text-right rtl:text-right rtl:sm:text-left space-y-1 text-xs sm:text-sm">
                                <h2 className="text-base sm:text-lg font-bold">{globalSettings?.company_name || 'Company Name'}</h2>
                                <p>{globalSettings?.company_address || 'Company Address'}</p>
                                <p>{globalSettings?.company_city || 'City'}, {globalSettings?.company_state || 'State'}</p>
                                <p>{globalSettings?.company_country || 'Country'} - {globalSettings?.company_zipcode || 'Zipcode'}</p>
                            </div>
                        </div>

                        {/* Products Table */}
                        <Card className="mb-4 dark:bg-black dark:border-gray-700 overflow-hidden">
                            <CardContent className="p-0 overflow-x-auto dark:bg-black">
                                <table className="w-full min-w-[550px] sm:min-w-[600px]">
                                    <thead className="bg-gray-50 dark:bg-gray-950">
                                        <tr>
                                            <th className="px-3 sm:px-4 py-2.5 sm:py-3 text-left rtl:text-right text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">{t('Product')}</th>
                                            <th className="px-3 sm:px-4 py-2.5 sm:py-3 text-center text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">{t('Qty')}</th>
                                            <th className="px-3 sm:px-4 py-2.5 sm:py-3 text-right rtl:text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">{t('Price')}</th>
                                            <th className="px-3 sm:px-4 py-2.5 sm:py-3 text-right rtl:text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">{t('Subtotal')}</th>
                                            <th className="px-3 sm:px-4 py-2.5 sm:py-3 text-right rtl:text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">{t('Discount')}</th>
                                            <th className="px-3 sm:px-4 py-2.5 sm:py-3 text-center text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">{t('Taxes')}</th>
                                            <th className="px-3 sm:px-4 py-2.5 sm:py-3 text-right rtl:text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">{t('Tax Amount')}</th>
                                            <th className="px-3 sm:px-4 py-2.5 sm:py-3 text-right rtl:text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase">{t('Total')}</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-gray-200 dark:divide-gray-700">
                                        {cart.map((item) => {
                                            const itemSubtotal = item.price * item.quantity;
                                            const discountAmount = item.item_discount_amount || 0;
                                            const discountedSubtotal = itemSubtotal - discountAmount;
                                            let itemTaxAmount = 0;
                                            let taxDisplay = '';
                                            if (item.taxes && item.taxes.length > 0) {
                                                const taxNames = item.taxes.map(tax => {
                                                    itemTaxAmount += (discountedSubtotal * tax.rate) / 100;
                                                    return `${tax.name} (${tax.rate}%)`;
                                                });
                                                taxDisplay = taxNames.join(', ');
                                            } else {
                                                taxDisplay = '-';
                                            }
                                            return (
                                                <tr key={item.id}>
                                                    <td className="px-3 sm:px-4 py-2.5 sm:py-3 text-left rtl:text-right">
                                                        <div>
                                                            <p className="text-xs sm:text-sm font-medium text-gray-900 dark:text-gray-100">{item.name}</p>
                                                            <p className="text-[11px] text-gray-500 dark:text-gray-400">{item.sku}</p>
                                                        </div>
                                                    </td>
                                                    <td className="px-3 sm:px-4 py-2.5 sm:py-3 text-center text-xs sm:text-sm">{item.quantity}</td>
                                                    <td className="px-3 sm:px-4 py-2.5 sm:py-3 text-right rtl:text-left text-xs sm:text-sm">{formatCurrency(item.price)}</td>
                                                    <td className="px-3 sm:px-4 py-2.5 sm:py-3 text-right rtl:text-left text-xs sm:text-sm">{formatCurrency(itemSubtotal)}</td>
                                                    <td className="px-3 sm:px-4 py-2.5 sm:py-3 text-right rtl:text-left text-xs sm:text-sm">
                                                        {discountAmount > 0 ? (
                                                            <span className="text-green-600 dark:text-green-400 font-medium">-{formatCurrency(discountAmount)}</span>
                                                        ) : (
                                                            <span className="text-gray-400 dark:text-gray-600">-</span>
                                                        )}
                                                    </td>
                                                    <td className="px-3 sm:px-4 py-2.5 sm:py-3 text-center text-xs">{taxDisplay}</td>
                                                    <td className="px-3 sm:px-4 py-2.5 sm:py-3 text-right rtl:text-left text-xs sm:text-sm">{formatCurrency(itemTaxAmount)}</td>
                                                    <td className="px-3 sm:px-4 py-2.5 sm:py-3 text-right rtl:text-left text-xs sm:text-sm font-medium">{formatCurrency(discountedSubtotal + itemTaxAmount)}</td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </CardContent>
                        </Card>

                        {/* Totals */}
                        <Card className="dark:bg-black dark:border-gray-700">
                            <CardContent className="p-3 sm:p-4 dark:bg-black">
                                <div className="space-y-1.5 sm:space-y-2">
                                    <div className="flex justify-between text-xs sm:text-sm">
                                        <span className="text-gray-600 dark:text-gray-400">{t('Subtotal')}:</span>
                                        <span className="text-gray-900 dark:text-gray-100">{formatCurrency(getSubtotal())}</span>
                                    </div>
                                    {getTotalDiscount() > 0 && (
                                        <div className="flex justify-between text-xs sm:text-sm">
                                            <span className="text-gray-600 dark:text-gray-400">{t('Discount')}:</span>
                                            <span className="text-red-600 dark:text-red-400">-{formatCurrency(getTotalDiscount())}</span>
                                        </div>
                                    )}
                                    <div className="flex justify-between text-xs sm:text-sm">
                                        <span className="text-gray-600 dark:text-gray-400">{t('Tax')}:</span>
                                        <span className="text-gray-900 dark:text-gray-100">{formatCurrency(getTaxAmount())}</span>
                                    </div>
                                    <Separator className="my-2 dark:bg-gray-700" />
                                    <div className="flex justify-between font-bold text-base sm:text-lg">
                                        <span className="text-gray-900 dark:text-gray-100">{t('Total')}:</span>
                                        <span className="text-green-600 dark:text-green-400">{formatCurrency(getTotal())}</span>
                                    </div>
                                </div>
                            </CardContent>
                        </Card>

                        {/* Action Buttons */}
                        <div className="flex flex-col-reverse sm:flex-row justify-end gap-2 mt-5 sm:mt-6">
                            <Button type="button" variant="outline" className="w-full sm:w-auto" onClick={() => setShowPaymentModal(false)}>
                                {t('Cancel')}
                            </Button>
                            <Button onClick={handlePayment} disabled={processing} className="w-full sm:w-auto">
                                {processing ? t('Processing...') : t('Complete Sale')}
                            </Button>
                        </div>
                    </div>
                </DialogContent>
            </Dialog>

            <ReceiptModal
                isOpen={showReceiptModal}
                onClose={handlePaymentComplete}
                completedSale={completedSale}
                globalSettings={globalSettings}
            />
        </>
    );
}

export default function Create(props: CreateProps) {
    return (
        <BrandProvider>
            <CreateContent {...props} />
        </BrandProvider>
    );
}
