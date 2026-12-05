import { useMemo } from 'react';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import InputError from '@/components/ui/input-error';
import { formatCurrency } from '@/utils/helpers';
import { Plus, Trash2 } from 'lucide-react';

interface Line {
    ingredient_id: number | '';
    quantity: number | '';
    unit: string;
    waste_percent: number | '';
}

interface Ingredient {
    id: number;
    name: string;
    sku: string | null;
    unit_name: string | null;
    cost: number;
}

interface Props {
    item: { id: number; name: string; sale_price: number };
    recipe: { lines: Line[]; notes: string | null; is_active: boolean };
    ingredients: Ingredient[];
    units: string[];
    [key: string]: unknown;
}

// Same conversion the server uses: how many base units (kg / L / pieces) one of this unit is.
const UNIT: Record<string, [string, number]> = {
    mg: ['mass', 0.000001], g: ['mass', 0.001], gm: ['mass', 0.001], kg: ['mass', 1],
    ml: ['volume', 0.001], l: ['volume', 1], ltr: ['volume', 1], litre: ['volume', 1],
    unit: ['count', 1], units: ['count', 1], pcs: ['count', 1], pc: ['count', 1], box: ['count', 1],
};

function factor(from: string, to: string | null): number | null {
    if (!to) return 1;
    const f = UNIT[from.toLowerCase()];
    const t = UNIT[to.toLowerCase()];
    if (!f || !t) return from.toLowerCase() === to.toLowerCase() ? 1 : null;
    return f[0] === t[0] ? f[1] / t[1] : null;
}

export default function Edit() {
    const { t } = useTranslation();
    const { item, recipe, ingredients, units } = usePage<Props>().props;
    useFlashMessages();

    // Cost of one stock unit (kg / L / pc) of each ingredient. Saved to the ingredient as its purchase price.
    const { data, setData, put, processing, errors } = useForm<{ lines: Line[]; notes: string; is_active: boolean; costs: Record<string, number | ''> }>({
        lines: recipe.lines.length ? recipe.lines : [],
        notes: recipe.notes ?? '',
        is_active: recipe.is_active,
        costs: Object.fromEntries(ingredients.map((i) => [String(i.id), i.cost])),
    });

    const byId = useMemo(() => new Map(ingredients.map((i) => [i.id, i])), [ingredients]);

    const lineCost = (line: Line): number | null => {
        const ing = line.ingredient_id === '' ? null : byId.get(Number(line.ingredient_id));
        if (!ing || line.quantity === '') return 0;
        const f = factor(line.unit, ing.unit_name);
        if (f === null) return null;
        return Number(line.quantity) * (1 + Number(line.waste_percent || 0) / 100) * f * Number(data.costs[String(ing.id)] || 0);
    };

    const total = data.lines.reduce((sum, l) => sum + (lineCost(l) ?? 0), 0);
    const margin = item.sale_price - total;

    const setLine = (index: number, patch: Partial<Line>) =>
        setData('lines', data.lines.map((l, i) => (i === index ? { ...l, ...patch } : l)));

    const addLine = () =>
        setData('lines', [...data.lines, { ingredient_id: '', quantity: '', unit: 'g', waste_percent: 0 }]);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        put(route('product-service.recipes.update', item.id));
    };

    const lineError = (i: number, key: string) => (errors as Record<string, string>)[`lines.${i}.${key}`];

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('Product & Service') },
                { label: t('Recipes (BoM)'), url: route('product-service.recipes.index') },
                { label: item.name },
            ]}
            pageTitle={`${t('Recipe')}: ${item.name}`}
        >
            <Head title={`${t('Recipe')}: ${item.name}`} />

            <form onSubmit={submit} className="space-y-6">
                <div className="grid gap-4 md:grid-cols-3">
                    <Card><CardHeader className="pb-1"><CardTitle className="text-sm text-muted-foreground">{t('Selling Price')}</CardTitle></CardHeader>
                        <CardContent className="text-2xl font-bold">{formatCurrency(item.sale_price)}</CardContent></Card>
                    <Card><CardHeader className="pb-1"><CardTitle className="text-sm text-muted-foreground">{t('Cost / Portion')}</CardTitle></CardHeader>
                        <CardContent className="text-2xl font-bold">{formatCurrency(total)}</CardContent></Card>
                    <Card><CardHeader className="pb-1"><CardTitle className="text-sm text-muted-foreground">{t('Margin')}</CardTitle></CardHeader>
                        <CardContent className={`text-2xl font-bold ${margin < 0 ? 'text-red-600 dark:text-red-300' : 'text-green-700 dark:text-green-300'}`}>
                            <bdi>{formatCurrency(margin)}</bdi>{item.sale_price > 0 && <span dir="ltr"> ({((margin / item.sale_price) * 100).toFixed(1)}%)</span>}
                        </CardContent></Card>
                </div>

                <Card>
                    <CardHeader className="flex flex-row items-center justify-between">
                        <CardTitle>{t('Ingredients per portion')}</CardTitle>
                        <Button type="button" size="sm" onClick={addLine}><Plus className="h-4 w-4 mr-1" />{t('Add ingredient')}</Button>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        <InputError message={(errors as Record<string, string>).lines} />
                        {data.lines.length === 0 && (
                            <p className="text-sm text-muted-foreground">{t('No ingredients yet. Add the raw materials used to make one portion.')}</p>
                        )}
                        {data.lines.map((line, i) => {
                            const ing = line.ingredient_id === '' ? null : byId.get(Number(line.ingredient_id));
                            const cost = lineCost(line);
                            return (
                                <div key={i} className="grid gap-3 md:grid-cols-[minmax(0,3fr)_1fr_1fr_1fr_1fr_1fr_auto] items-end border-b pb-3">
                                    <div>
                                        <Label>{t('Ingredient')}</Label>
                                        <Select value={line.ingredient_id === '' ? '' : String(line.ingredient_id)} onValueChange={(v) => setLine(i, { ingredient_id: Number(v) })}>
                                            <SelectTrigger><SelectValue placeholder={t('Select ingredient')} /></SelectTrigger>
                                            <SelectContent>
                                                {ingredients.map((o) => (
                                                    <SelectItem key={o.id} value={String(o.id)}>{o.name}{o.unit_name ? ` (${o.unit_name})` : ''}</SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        <InputError message={lineError(i, 'ingredient_id')} />
                                    </div>
                                    <div>
                                        <Label>{t('Quantity')}</Label>
                                        <Input type="number" step="any" min="0" value={line.quantity} onChange={(e) => setLine(i, { quantity: e.target.value === '' ? '' : Number(e.target.value) })} />
                                        <InputError message={lineError(i, 'quantity')} />
                                    </div>
                                    <div>
                                        <Label>{t('Unit')}</Label>
                                        <Select value={line.unit} onValueChange={(v) => setLine(i, { unit: v })}>
                                            <SelectTrigger><SelectValue /></SelectTrigger>
                                            <SelectContent>{units.map((u) => <SelectItem key={u} value={u}>{u}</SelectItem>)}</SelectContent>
                                        </Select>
                                        <InputError message={lineError(i, 'unit')} />
                                    </div>
                                    <div>
                                        <Label>{t('Waste %')}</Label>
                                        <Input type="number" step="any" min="0" max="100" value={line.waste_percent} onChange={(e) => setLine(i, { waste_percent: e.target.value === '' ? '' : Number(e.target.value) })} />
                                    </div>
                                    <div>
                                        <Label>{ing?.unit_name ? t('Cost per {{unit}}', { unit: ing.unit_name }) : t('Cost per unit')}</Label>
                                        <Input
                                            type="number"
                                            step="0.01"
                                            min="0"
                                            disabled={!ing}
                                            value={ing ? data.costs[String(ing.id)] ?? '' : ''}
                                            onChange={(e) => ing && setData('costs', { ...data.costs, [String(ing.id)]: e.target.value === '' ? '' : Number(e.target.value) })}
                                        />
                                        <InputError message={ing ? (errors as Record<string, string>)[`costs.${ing.id}`] : undefined} />
                                    </div>
                                    <div>
                                        <Label>{t('Cost')}</Label>
                                        <div className="h-9 flex items-center text-sm">
                                            {cost === null ? <span className="text-red-600 dark:text-red-300">{t('Unit mismatch')}</span> : formatCurrency(cost)}
                                            {ing && <span className="ml-1 text-xs text-muted-foreground">/{ing.unit_name}</span>}
                                        </div>
                                    </div>
                                    <Button type="button" variant="ghost" size="sm" className="text-red-600 dark:text-red-300" onClick={() => setData('lines', data.lines.filter((_, x) => x !== i))}>
                                        <Trash2 className="h-4 w-4" />
                                    </Button>
                                </div>
                            );
                        })}
                    </CardContent>
                </Card>

                <Card>
                    <CardContent className="pt-6 space-y-4">
                        <div>
                            <Label>{t('Notes')}</Label>
                            <Textarea value={data.notes} onChange={(e) => setData('notes', e.target.value)} rows={3} />
                        </div>
                        <label className="flex items-center gap-2 text-sm">
                            <input type="checkbox" checked={data.is_active} onChange={(e) => setData('is_active', e.target.checked)} />
                            {t('Recipe is active (raw materials are deducted when this item is sold)')}
                        </label>
                    </CardContent>
                </Card>

                <div className="flex justify-end gap-2">
                    <Button asChild variant="outline"><Link href={route('product-service.recipes.index')}>{t('Cancel')}</Link></Button>
                    <Button type="submit" disabled={processing}>{t('Save recipe')}</Button>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}
