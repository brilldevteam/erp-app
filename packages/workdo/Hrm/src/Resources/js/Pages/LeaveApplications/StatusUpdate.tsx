import React from 'react';
import { DialogContent, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { useForm, router } from "@inertiajs/react";
import { useTranslation } from 'react-i18next';
import { Button } from "@/components/ui/button";
import { Label } from '@/components/ui/label';
import InputError from '@/components/ui/input-error';
import { Textarea } from '@/components/ui/textarea';
import { LeaveApplication } from './types';

interface StatusUpdateProps {
    leaveapplication: LeaveApplication;
    onSuccess: () => void;
}

export default function StatusUpdate({ leaveapplication, onSuccess }: StatusUpdateProps) {
    const { t } = useTranslation();
    const [activeButton, setActiveButton] = React.useState<'approve' | 'reject' | null>(null);
    const { data, setData, processing, errors } = useForm({
        approver_comment: '',
    });

    const handleApprove = () => {
        setActiveButton('approve');
        router.put(route('hrm.leave-applications.updateStatus', leaveapplication.id), {
            status: 'approved',
            approver_comment: data.approver_comment,
        }, {
            onSuccess: () => {
                setActiveButton(null);
                onSuccess();
            }
        });
    };

    const handleReject = () => {
        setActiveButton('reject');
        router.put(route('hrm.leave-applications.updateStatus', leaveapplication.id), {
            status: 'rejected',
            approver_comment: data.approver_comment,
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
                <DialogTitle>{t('Update Leave Status')}</DialogTitle>
            </DialogHeader>
            <div className="space-y-4">
                <div>
                    <Label htmlFor="approver_comment">{t('Comment')}</Label>
                    <Textarea
                        id="approver_comment"
                        value={data.approver_comment}
                        onChange={(e) => setData('approver_comment', e.target.value)}
                        placeholder={t('Enter your comment...')}
                        rows={3}
                    />
                    <InputError message={errors.approver_comment} />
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
