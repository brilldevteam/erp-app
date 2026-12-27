import { useTranslation } from 'react-i18next';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { Field, selectClass, todayIso } from './hra-kit';
import { ActionDialog, ExitEmployeeOpt, personLabel } from './exit-kit';

/**
 * Marks an employee as absconded (POST hra.exits.absconded). Pass `employees` to pick one (list page) or `employeeId` for a fixed employee (case page).
 * Pay is frozen and a case of type absconded is opened with the task "Report to the authorities".
 */
export default function AbscondedDialog({ employees, employeeId, onClose }: { employees?: ExitEmployeeOpt[]; employeeId?: number; onClose: () => void }) {
    const { t } = useTranslation();
    return (
        <ActionDialog
            title={t('Mark as absconded')}
            description={t('Pay is frozen from this moment and a case is opened with the task to report to the authorities.')}
            url={route('hra.exits.absconded')}
            initial={{ employee_id: employeeId ?? '', date: todayIso(), reason: '' }}
            submitLabel={t('Mark as absconded')}
            destructive
            canSubmit={d => Boolean(d.employee_id) && Boolean(d.date) && String(d.reason).trim() !== ''}
            onClose={onClose}
        >
            {f => (
                <>
                    {employees && (
                        <Field label={t('Employee')} required error={f.errors.employee_id}>
                            <select className={`${selectClass} h-11`} value={f.data.employee_id} onChange={e => f.setData('employee_id', e.target.value)} required>
                                <option value="">{t('Select an employee')}</option>
                                {employees.map(e => <option key={e.id} value={e.id}>{personLabel(e)}</option>)}
                            </select>
                        </Field>
                    )}
                    <Field label={t('Absent since')} required error={f.errors.date} hint={t('The date cannot be in the future.')}>
                        <Input type="date" className="h-11" max={todayIso()} value={f.data.date} onChange={e => f.setData('date', e.target.value)} required />
                    </Field>
                    <Field label={t('Reason')} required error={f.errors.reason}>
                        <Textarea rows={3} maxLength={2000} value={f.data.reason} onChange={e => f.setData('reason', e.target.value)} required />
                    </Field>
                </>
            )}
        </ActionDialog>
    );
}
