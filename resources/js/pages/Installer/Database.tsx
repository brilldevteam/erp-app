import { Head, Link, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';
import { useTranslation } from 'react-i18next';

export default function Database() {
    const { t } = useTranslation();
    const { post, processing, errors } = useForm();

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('installer.database.store'), {
            onSuccess: () => {
                window.location.href = route('installer.addons');
            },
            onError: (errors) => {
                console.log('Database setup errors:', errors);
            }
        });
    };

    return (
        <>
            <Head title={t('Installation - Database Setup')} />
            <div className="min-h-screen bg-gray-50 dark:bg-white/5 flex flex-col justify-center py-12 sm:px-6 lg:px-8">
                <div className="sm:mx-auto sm:w-full sm:max-w-md">
                    <div className="bg-white dark:bg-card py-8 px-4 shadow sm:rounded-lg sm:px-10">
                        <h2 className="text-2xl font-bold text-gray-900 dark:text-slate-100 mb-6">{t('Database Setup')}</h2>
                        
                        <div className="mb-6">
                            <p className="text-gray-600 dark:text-slate-300 mb-4">
                                {t('This step will create the database tables and seed initial data.')}
                            </p>
                            <div className="bg-blue-50 dark:bg-blue-950/40 border border-blue-200 dark:border-blue-800/60 rounded-md p-4">
                                <h3 className="font-semibold text-blue-800 dark:text-blue-300 mb-2">{t('What will happen')}:</h3>
                                <ul className="text-sm text-blue-700 dark:text-blue-300 space-y-1">
                                    <li>• {t('Run database migrations')}</li>
                                    <li>• {t('Seed initial data')}</li>
                                    <li>• {t('Create default roles and permissions')}</li>
                                    <li>• {t('Setup system settings')}</li>
                                </ul>
                            </div>
                        </div>

                        {(errors as any).database && (
                            <div className="mb-4 p-4 bg-red-50 dark:bg-red-950/40 border border-red-200 dark:border-red-800/60 rounded-md">
                                <p className="text-red-700 dark:text-red-300">{(errors as any).database}</p>
                            </div>
                        )}
                        
                        <form onSubmit={submit}>
                            {processing && (
                                <div className="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
                                    <div className="bg-white dark:bg-card p-6 rounded-lg shadow-lg text-center">
                                        <div className="animate-spin rounded-full h-8 w-8 border-b-2 border-indigo-600 mx-auto mb-4"></div>
                                        <p>{t('Setting up database...')}</p>
                                    </div>
                                </div>
                            )}
                            <div className="flex justify-between">
                                <Link
                                    href={route('installer.environment')}
                                    className="py-2 px-4 border border-gray-300 dark:border-white/10 rounded-md shadow-sm text-sm font-medium text-gray-700 dark:text-slate-300 bg-white dark:bg-card hover:bg-gray-50 dark:hover:bg-white/5"
                                >
                                    {t('Back')}
                                </Link>
                                <button
                                    type="submit"
                                    disabled={processing}
                                    className="py-2 px-4 border border-transparent rounded-md shadow-sm text-sm font-medium text-white bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50"
                                >
                                    {processing ? t('Setting up Database...') : t('Setup Database')}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </>
    );
}