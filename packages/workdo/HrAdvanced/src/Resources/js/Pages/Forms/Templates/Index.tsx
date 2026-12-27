import { Head, Link, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { FileText, Pencil, Printer } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { EmptyList, IconTile, Pill, RowActions, RowTitle, TableCard, TableRow } from '@/components/list-kit';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useLocalName } from '../../../Components/hra-kit';

interface TemplateRow {
    id: number;
    code: string;
    name_en: string;
    name_ar: string | null;
    number_prefix: string;
    chain_code: string;
    is_active: boolean;
    current_revision: number | null;
    format_no: string | null;
    format_is_placeholder: boolean;
    has_draft: boolean;
    draft_revision: number | null;
    forms_count: number;
}

interface Props { templates: TemplateRow[]; [key: string]: unknown }

const GRID = 'xl:grid-cols-[minmax(0,1.5fr)_90px_minmax(0,1fr)_minmax(0,1.2fr)_80px_96px]';

export default function Index() {
    const { t } = useTranslation();
    const { templates } = usePage<Props>().props;
    const name = useLocalName();
    useFlashMessages();

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('HR Advanced') }, { label: t('Forms'), url: route('hra.forms.index') }, { label: t('Form templates') }]}
            pageTitle={t('Form templates')}
        >
            <Head title={t('Form templates')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <p className="text-sm text-muted-foreground">{t('Each change creates a new revision. Forms already created keep the revision they were made with.')}</p>
                <TableCard
                    gridClass={GRID}
                    headers={[{ label: t('Form') }, { label: t('Prefix') }, { label: t('Approval chain') }, { label: t('Revision') }, { label: t('Forms'), right: true }, { label: '' }]}
                    isEmpty={!templates.length}
                    empty={<EmptyList icon={FileText} title={t('No form templates')} description={t('Templates appear here once HR Advanced is set up for the company.')} />}
                >
                    {templates.map(row => (
                        <TableRow key={row.id} gridClass={GRID} onClick={() => router.visit(route('hra.forms.templates.edit', row.id))}>
                            <div className="flex min-w-0 items-center gap-3.5">
                                <IconTile icon={FileText} tone={row.is_active ? 'blue' : 'slate'} />
                                <RowTitle title={name(row.name_en, row.name_ar)} subtitle={<bdi dir="ltr">{row.code}</bdi>} />
                            </div>
                            <p className="text-sm"><bdi dir="ltr" className="font-medium">{row.number_prefix}</bdi></p>
                            <p className="text-sm"><bdi dir="ltr">{row.chain_code}</bdi></p>
                            <div className="flex flex-wrap items-center gap-1.5 text-sm">
                                {row.current_revision !== null ? <span>{t('Revision')} <bdi dir="ltr">{row.current_revision}</bdi></span> : <span className="text-slate-400">-</span>}
                                {row.format_no && <bdi dir="ltr" className="text-muted-foreground">{row.format_no}</bdi>}
                                {row.format_is_placeholder && <Pill tone="amber">{t('Placeholder')}</Pill>}
                                {row.has_draft && <Pill tone="blue">{t('Draft revision pending')}{row.draft_revision !== null ? <> <bdi dir="ltr">{row.draft_revision}</bdi></> : null}</Pill>}
                            </div>
                            <p className="text-sm tabular-nums xl:text-end"><span className="text-muted-foreground xl:hidden">{t('Forms')}: </span><bdi>{row.forms_count}</bdi></p>
                            <RowActions>
                                <Button variant="ghost" size="icon" className="h-10 w-10 rounded-lg" title={t('Blank print')} aria-label={t('Blank print')} asChild>
                                    <a href={route('hra.forms.blank.print', row.code)} target="_blank" rel="noopener"><Printer className="h-4 w-4" /></a>
                                </Button>
                                <Button variant="ghost" size="icon" className="h-10 w-10 rounded-lg" title={t('Edit')} aria-label={t('Edit')} asChild>
                                    <Link href={route('hra.forms.templates.edit', row.id)}><Pencil className="h-4 w-4" /></Link>
                                </Button>
                            </RowActions>
                        </TableRow>
                    ))}
                </TableCard>
            </div>
        </AuthenticatedLayout>
    );
}
