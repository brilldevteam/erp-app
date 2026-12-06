import { useState } from "react";
import { useTranslation } from "react-i18next";
import { Calculator, Check, Copy, Delete } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Popover, PopoverContent, PopoverTrigger } from "@/components/ui/popover";
import { Tooltip, TooltipContent, TooltipTrigger } from "@/components/ui/tooltip";
import { cn } from "@/lib/utils";

type Operator = '+' | '−' | '×' | '÷';

const KEY_TO_OPERATOR: Record<string, Operator> = { '+': '+', '-': '−', '*': '×', 'x': '×', '/': '÷' };

const apply = (a: number, b: number, op: Operator): number => {
    switch (op) {
        case '+': return a + b;
        case '−': return a - b;
        case '×': return a * b;
        case '÷': return b === 0 ? NaN : a / b;
    }
};

// Trims float noise such as 0.1 + 0.2 = 0.30000000000000004
const clean = (n: number) => (Number.isFinite(n) ? String(parseFloat(n.toPrecision(12))) : 'Error');

export function HeaderCalculator({ triggerClassName }: { triggerClassName: string }) {
    const { t } = useTranslation();
    const [display, setDisplay] = useState('0');
    const [stored, setStored] = useState<number | null>(null);
    const [operator, setOperator] = useState<Operator | null>(null);
    // True right after an operator or "=", so the next digit starts a new number
    const [fresh, setFresh] = useState(true);
    const [copied, setCopied] = useState(false);

    const current = () => (display === 'Error' ? 0 : parseFloat(display));

    const inputDigit = (digit: string) => {
        if (fresh || display === 'Error') {
            setDisplay(digit === '.' ? '0.' : digit);
            setFresh(false);
            return;
        }
        if (digit === '.' && display.includes('.')) return;
        if (display.replace(/[-.]/g, '').length >= 15) return;
        setDisplay(display === '0' && digit !== '.' ? digit : display + digit);
    };

    const chooseOperator = (op: Operator) => {
        if (stored !== null && operator && !fresh) {
            const result = clean(apply(stored, current(), operator));
            setDisplay(result);
            setStored(result === 'Error' ? null : parseFloat(result));
        } else {
            setStored(current());
        }
        setOperator(op);
        setFresh(true);
    };

    const equals = () => {
        if (stored === null || !operator) return;
        setDisplay(clean(apply(stored, current(), operator)));
        setStored(null);
        setOperator(null);
        setFresh(true);
    };

    const clearAll = () => {
        setDisplay('0');
        setStored(null);
        setOperator(null);
        setFresh(true);
    };

    const backspace = () => {
        if (fresh || display === 'Error') return;
        setDisplay(display.length > 1 && display !== '-0' ? display.slice(0, -1) : '0');
    };

    const percent = () => setDisplay(clean(current() / 100));

    const copy = async () => {
        try {
            await navigator.clipboard.writeText(display);
            setCopied(true);
            setTimeout(() => setCopied(false), 1500);
        } catch {
            // Clipboard unavailable (insecure context): nothing to do
        }
    };

    const onKeyDown = (e: React.KeyboardEvent) => {
        if (/^[0-9.]$/.test(e.key)) inputDigit(e.key);
        else if (KEY_TO_OPERATOR[e.key]) chooseOperator(KEY_TO_OPERATOR[e.key]);
        else if (e.key === 'Enter' || e.key === '=') equals();
        else if (e.key === 'Backspace') backspace();
        else if (e.key === 'Delete') clearAll();
        else if (e.key === '%') percent();
        else return;
        e.preventDefault();
    };

    const keys: Array<{ label: React.ReactNode; onClick: () => void; kind?: 'op' | 'fn' | 'eq'; wide?: boolean; active?: boolean }> = [
        { label: 'C', onClick: clearAll, kind: 'fn' },
        { label: <Delete className="h-4 w-4" />, onClick: backspace, kind: 'fn' },
        { label: '%', onClick: percent, kind: 'fn' },
        { label: '÷', onClick: () => chooseOperator('÷'), kind: 'op', active: operator === '÷' && fresh },
        ...['7', '8', '9'].map((d) => ({ label: d, onClick: () => inputDigit(d) })),
        { label: '×', onClick: () => chooseOperator('×'), kind: 'op', active: operator === '×' && fresh },
        ...['4', '5', '6'].map((d) => ({ label: d, onClick: () => inputDigit(d) })),
        { label: '−', onClick: () => chooseOperator('−'), kind: 'op', active: operator === '−' && fresh },
        ...['1', '2', '3'].map((d) => ({ label: d, onClick: () => inputDigit(d) })),
        { label: '+', onClick: () => chooseOperator('+'), kind: 'op', active: operator === '+' && fresh },
        { label: '0', onClick: () => inputDigit('0'), wide: true },
        { label: '.', onClick: () => inputDigit('.') },
        { label: '=', onClick: equals, kind: 'eq' },
    ];

    return (
        <Popover>
            <Tooltip delayDuration={0}>
                <TooltipTrigger asChild>
                    <PopoverTrigger asChild>
                        <Button variant="ghost" size="icon" className={triggerClassName}>
                            <Calculator className="h-4 w-4" />
                            <span className="sr-only">{t('Calculator')}</span>
                        </Button>
                    </PopoverTrigger>
                </TooltipTrigger>
                <TooltipContent>{t('Calculator')}</TooltipContent>
            </Tooltip>
            <PopoverContent align="end" collisionPadding={12} className="w-[calc(100vw-1.5rem)] max-w-72 rounded-xl p-3" onKeyDown={onKeyDown}>
                <div className="mb-3 rounded-lg bg-muted/60 px-3 py-2.5" dir="ltr">
                    <div className="flex h-4 items-center justify-between text-xs text-muted-foreground">
                        <span>{stored !== null && operator ? `${stored} ${operator}` : ''}</span>
                        <button
                            type="button"
                            onClick={copy}
                            className="flex items-center gap-1 transition-colors hover:text-primary"
                            title={t('Copy')}
                        >
                            {copied ? <Check className="h-3.5 w-3.5 text-emerald-500" /> : <Copy className="h-3.5 w-3.5" />}
                        </button>
                    </div>
                    <div className="mt-1 truncate text-end text-2xl font-semibold tabular-nums">{display}</div>
                </div>
                <div className="grid grid-cols-4 gap-1.5" dir="ltr">
                    {keys.map((key, index) => (
                        <button
                            key={index}
                            type="button"
                            onClick={key.onClick}
                            className={cn(
                                "flex h-11 items-center justify-center rounded-lg text-base font-medium transition-colors",
                                key.wide && "col-span-2",
                                !key.kind && "bg-background border hover:bg-muted",
                                key.kind === 'fn' && "bg-muted text-muted-foreground hover:bg-muted/70 hover:text-foreground",
                                key.kind === 'op' && (key.active ? "bg-primary text-primary-foreground" : "bg-primary/10 text-primary hover:bg-primary/20"),
                                key.kind === 'eq' && "bg-primary text-primary-foreground hover:bg-primary/90"
                            )}
                        >
                            {key.label}
                        </button>
                    ))}
                </div>
            </PopoverContent>
        </Popover>
    );
}
