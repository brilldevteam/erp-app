import { ComponentProps } from 'react';
import { Input } from '@/components/ui/input';

/** An input on screen, plain text on paper: an input box would cut long text off when the page is printed. */
export default function PrintInput({ className = '', ...props }: ComponentProps<typeof Input>) {
    return (
        <>
            <Input {...props} className={`${className} print:hidden`} />
            <span className="hidden print:inline">{props.value}</span>
        </>
    );
}
