import { DialogContent, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { useForm, router } from "@inertiajs/react";
import { useTranslation } from 'react-i18next';
import { Button } from "@/components/ui/button";
import { Label } from '@/components/ui/label';
import InputError from '@/components/ui/input-error';
import { Textarea } from '@/components/ui/textarea';
import React from 'react';

interface WarningResponseProps {
    warning: any;
    onSuccess: () => void;
}

interface WarningResponseFormData {
    employee_response: string;
}

export default function WarningResponse({ warning, onSuccess }: WarningResponseProps) {
    const { t } = useTranslation();
    const [activeButton, setActiveButton] = React.useState<'approve' | 'reject' | null>(null);
    const { data, setData, processing, errors } = useForm<WarningResponseFormData>({
        employee_response: warning.employee_response || '',
    });

    const handleApprove = () => {
        setActiveButton('approve');
        router.put(route('hrm.warnings.response', warning.id), {
            status: 'approved',
            employee_response: data.employee_response,
        }, {
            onSuccess: () => {
                setActiveButton(null);
                onSuccess();
            }
        });
    };

    const handleReject = () => {
        setActiveButton('reject');
        router.put(route('hrm.warnings.response', warning.id), {
            status: 'rejected',
            employee_response: data.employee_response,
        }, {
            onSuccess: () => {
                setActiveButton(null);
                onSuccess();
            }
        });
    };

    return (
        <DialogContent>
            <DialogHeader>
                <DialogTitle>{t('Response')}</DialogTitle>
            </DialogHeader>
            <div className="space-y-4">
                <div>
                    <Label htmlFor="employee_response">{t('Response')}</Label>
                    <Textarea
                        id="employee_response"
                        value={data.employee_response}
                        onChange={(e) => setData('employee_response', e.target.value)}
                        placeholder={t('Enter Response')}
                        rows={3}
                    />
                    <InputError message={errors.employee_response} />
                </div>
                
                <div className="flex justify-end gap-2">
                    <Button
                        onClick={handleReject}
                        disabled={processing}
                        variant="destructive"
                    >
                        {activeButton === 'reject' ? t('Rejecting...') : t('Reject')}
                    </Button>
                    <Button
                        onClick={handleApprove}
                        disabled={processing}
                    >
                        {activeButton === 'approve' ? t('Approving...') : t('Approve')}
                    </Button>
                </div>
            </div>
        </DialogContent>
    );
}