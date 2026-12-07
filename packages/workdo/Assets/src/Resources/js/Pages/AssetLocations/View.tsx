import { DialogContent, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { useTranslation } from 'react-i18next';
import { MapPin, Hash, Layers, Building2, MapPinned, Phone, Mail, User, FileText, CheckCircle2, CircleX, DoorOpen, Warehouse } from "lucide-react";
import { AssetLocation } from './types';

interface ViewProps {
    assetLocation: AssetLocation;
}

const typeIconMap: Record<string, { icon: React.ElementType; color: string; bgColor: string }> = {
    building:  { icon: Building2,  color: 'text-blue-600 dark:text-blue-300',   bgColor: 'bg-blue-50 dark:bg-blue-950/40'   },
    floor:     { icon: Layers,     color: 'text-violet-600 dark:text-violet-300', bgColor: 'bg-violet-50 dark:bg-violet-950/40' },
    room:      { icon: DoorOpen,   color: 'text-pink-600 dark:text-pink-300',   bgColor: 'bg-pink-50 dark:bg-pink-950/40'   },
    warehouse: { icon: Warehouse,  color: 'text-orange-600 dark:text-orange-300', bgColor: 'bg-orange-50 dark:bg-orange-950/40' },
    site:      { icon: MapPinned,  color: 'text-teal-600 dark:text-teal-300',   bgColor: 'bg-teal-50 dark:bg-teal-950/40'   },
};

function InfoRow({ icon: Icon, iconColor, label, value }: {
    icon: React.ElementType; iconColor: string; label: string; value: React.ReactNode;
}) {
    return (
        <div className="flex items-start gap-3 p-3 rounded-lg bg-gradient-to-br from-gray-50 to-gray-100/50 dark:from-gray-700 dark:to-gray-700/50 border border-gray-200/60 dark:border-gray-600 hover:shadow-sm transition-shadow">
            <div className="mt-0.5">
                <Icon className={`h-4 w-4 ${iconColor}`} />
            </div>
            <div className="flex-1 min-w-0">
                <p className="text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">{label}</p>
                <p className="text-sm font-semibold text-gray-900 dark:text-gray-100 break-words">{value || '—'}</p>
            </div>
        </div>
    );
}

export default function View({ assetLocation }: ViewProps) {
    const { t } = useTranslation();
    const typeConfig = typeIconMap[assetLocation.type] ?? typeIconMap.site;
    const TypeIcon = typeConfig.icon;

    const hasAddress = assetLocation.address || assetLocation.city || assetLocation.state || assetLocation.country || assetLocation.postal_code;
    const hasContact = assetLocation.contact_person || assetLocation.contact_phone || assetLocation.contact_email;

    return (
        <DialogContent className="max-w-3xl max-h-[90vh] overflow-hidden flex flex-col p-0">
            {/* Header */}

            <DialogHeader className="px-6 py-5 border-b bg-gray-50 dark:bg-gray-800">
                <div className="flex items-center gap-3 min-w-0">
                    <div className="min-w-0">
                        <DialogTitle className="text-gray-900 dark:text-gray-100 text-xl font-semibold">{t('Location Details')}</DialogTitle>
                    </div>
                </div>
            </DialogHeader>
            <div className="overflow-y-auto p-6 space-y-5 bg-gray-50/50 dark:bg-gray-900/50">
                {/* Basic Info */}
                <div className="rounded-2xl border border-gray-200 dark:border-gray-600 bg-white dark:bg-gray-700 shadow-sm p-5">
                    <div className="flex items-center gap-2 mb-4">
                        <div className="h-1 w-1 rounded-full bg-primary"></div>
                        <h3 className="text-xs font-bold text-gray-900 dark:text-gray-100 uppercase tracking-wider">{t('Location Information')}</h3>
                    </div>
                    <div className="grid grid-cols-1 md:grid-cols-3 gap-3">
                        <InfoRow icon={Hash}     iconColor="text-slate-600 dark:text-slate-300"   label={t('Location Code')} value={assetLocation.code} />
                        <InfoRow icon={TypeIcon} iconColor={typeConfig.color} label={t('Location Type')} value={t(assetLocation.type.charAt(0).toUpperCase() + assetLocation.type.slice(1))} />
                        <div className="flex items-start gap-3 p-3 rounded-lg bg-gradient-to-br from-gray-50 to-gray-100/50 dark:from-gray-600 dark:to-gray-600/50 border border-gray-200/60 dark:border-gray-500 hover:shadow-sm transition-shadow">
                            <div className="mt-0.5">
                                {assetLocation.is_active ? <CheckCircle2 className="h-4 w-4 text-green-600 dark:text-green-300" /> : <CircleX className="h-4 w-4 text-red-600 dark:text-red-300" />}
                            </div>
                            <div className="flex-1 min-w-0">
                                <p className="text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">{t('Status')}</p>
                                <span className={`inline-flex items-center px-2 py-1 rounded-full text-xs font-semibold ${
                                    assetLocation.is_active 
                                        ? 'bg-green-100 dark:bg-green-950/40 text-green-700 dark:text-green-300 ' 
                                        : 'bg-red-100 dark:bg-red-950/40 text-red-700 dark:text-red-300'
                                }`}>
                                    {assetLocation.is_active ? t('Active') : t('Inactive')}
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                {/* Address */}
                {hasAddress && (
                    <div className="rounded-2xl border border-gray-200 dark:border-gray-600 bg-white dark:bg-gray-700 shadow-sm p-5">
                        <div className="flex items-center gap-2 mb-4">
                            <div className="h-1 w-1 rounded-full bg-blue-600"></div>
                            <h3 className="text-xs font-bold text-gray-900 dark:text-gray-100 uppercase tracking-wider">{t('Address Details')}</h3>
                        </div>
                        <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
                            {assetLocation.address && (
                                <div className="col-span-full">
                                    <InfoRow icon={MapPinned} iconColor="text-blue-600 dark:text-blue-300" label={t('Street Address')} value={assetLocation.address} />
                                </div>
                            )}
                            {assetLocation.city        && <InfoRow icon={Building2} iconColor="text-indigo-600 dark:text-indigo-300" label={t('City')}        value={assetLocation.city} />}
                            {assetLocation.state       && <InfoRow icon={Layers}    iconColor="text-violet-600 dark:text-violet-300" label={t('State/Province')} value={assetLocation.state} />}
                            {assetLocation.country     && <InfoRow icon={MapPin}    iconColor="text-teal-600 dark:text-teal-300"   label={t('Country')}     value={assetLocation.country} />}
                            {assetLocation.postal_code && <InfoRow icon={Hash}      iconColor="text-orange-600 dark:text-orange-300" label={t('Postal Code')} value={assetLocation.postal_code} />}
                        </div>
                    </div>
                )}

                {/* Contact */}
                {hasContact && (
                    <div className="rounded-2xl border border-gray-200 dark:border-gray-600 bg-white dark:bg-gray-700 shadow-sm p-5">
                        <div className="flex items-center gap-2 mb-4">
                            <div className="h-1 w-1 rounded-full bg-green-600"></div>
                            <h3 className="text-xs font-bold text-gray-900 dark:text-gray-100 uppercase tracking-wider">{t('Contact Information')}</h3>
                        </div>
                        <div className="grid grid-cols-1 md:grid-cols-3 gap-3">
                            {assetLocation.contact_person && <InfoRow icon={User}  iconColor="text-blue-600 dark:text-blue-300"  label={t('Contact Person')} value={assetLocation.contact_person} />}
                            {assetLocation.contact_phone  && <InfoRow icon={Phone} iconColor="text-green-600 dark:text-green-300" label={t('Phone Number')}   value={assetLocation.contact_phone} />}
                            {assetLocation.contact_email  && <InfoRow icon={Mail}  iconColor="text-rose-600 dark:text-rose-300"  label={t('Email Address')}  value={assetLocation.contact_email} />}
                        </div>
                    </div>
                )}

                {/* Description */}
                {assetLocation.description && (
                    <div className="rounded-2xl border border-gray-200 dark:border-gray-600 bg-white dark:bg-gray-700 shadow-sm p-5">
                        <div className="flex items-center gap-2 mb-4">
                            <div className="h-1 w-1 rounded-full bg-purple-600"></div>
                            <h3 className="text-xs font-bold text-gray-900 dark:text-gray-100 uppercase tracking-wider">{t('Additional Notes')}</h3>
                        </div>
                        <div className="flex items-start gap-3 p-4 bg-gradient-to-br from-gray-50 to-gray-100/50 dark:from-gray-600 dark:to-gray-600/50 rounded-xl border border-gray-200/60 dark:border-gray-500">
                            <FileText className="h-5 w-5 text-purple-600 dark:text-purple-300 flex-shrink-0 mt-0.5" />
                            <p className="text-sm text-gray-700 dark:text-gray-300 leading-relaxed">{assetLocation.description}</p>
                        </div>
                    </div>
                )}
            </div>
        </DialogContent>
    );
}
