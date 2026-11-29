import { router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { useWorkspaceMode } from '@/hooks/use-workspace';

/*
 * The company default for the menu (Classic or Workspace), shown on Home and in Settings > System. It posts to the same
 * endpoint in both places, which only a company admin (edit-system-settings) may use; the server checks it again.
 */
export function CompanyMenuDefaultText() {
    const { t } = useTranslation();
    const { companyDefault, hasOwnChoice } = useWorkspaceMode();
    return (
        <>
            {companyDefault === 'workspace'
                ? t('People who have not chosen a menu for themselves see the workspace menu. Anyone can still switch to the classic menu.')
                : t('People who have not chosen a menu for themselves see the classic menu. Anyone can still try the workspace menu.')}
            {hasOwnChoice ? ' ' + t('Your own choice in this browser is kept.') : ''}
        </>
    );
}

export default function CompanyMenuDefaultPicker() {
    const { t } = useTranslation();
    const { companyDefault, canManageDefault } = useWorkspaceMode();
    if (!canManageDefault) return null;

    return (
        <div className="inline-flex rounded-lg border p-0.5" role="group" aria-label={t('Menu for your company')}>
            {(['classic', 'workspace'] as const).map(option => (
                <Button key={option} size="sm" variant={companyDefault === option ? 'default' : 'ghost'} aria-pressed={companyDefault === option}
                    onClick={() => companyDefault !== option && router.post(route('workspace.default.update'), { mode: option }, { preserveScroll: true })}>
                    {option === 'workspace' ? t('Workspace menu') : t('Classic menu')}
                </Button>
            ))}
        </div>
    );
}
