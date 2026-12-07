import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { ChevronDown, ChevronUp, HelpCircle } from 'lucide-react';
import PublicLayout from './components/PublicLayout';

interface FAQProps {
    faqSettings?: {
        faq_title: string;
        faq_description: string;
        faq_questions: Array<{
            title: string;
            description: string;
        }>;
    } | null;
}

export default function FAQ({ faqSettings }: FAQProps) {
    const { t } = useTranslation();
    const [openFaq, setOpenFaq] = useState<number | null>(0);

    const faqs = faqSettings?.faq_questions || [];

    const toggleFaq = (index: number) => {
        setOpenFaq(openFaq === index ? null : index);
    };

    return (
        <PublicLayout
            title={faqSettings?.faq_title || t('Frequently Asked Questions')}
        >
            {/* Hero Section */}
            <section className="bg-gradient-to-br from-blue-50 dark:from-blue-950/40 to-indigo-100 dark:to-indigo-950/40 py-20">
                <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 text-center">
                    <div className="w-20 h-20 bg-blue-600 rounded-full flex items-center justify-center mx-auto mb-6 shadow-lg">
                        <HelpCircle className="h-10 w-10 text-white" />
                    </div>
                    <h1 className="text-5xl font-bold text-gray-900 dark:text-slate-100 mb-6">
                        {faqSettings?.faq_title || t('Frequently Asked Questions')}
                    </h1>
                    <p className="text-xl text-gray-600 dark:text-slate-300 max-w-3xl mx-auto">
                        {faqSettings?.faq_description || t('Find answers to common questions about our appointment booking system.')}
                    </p>
                </div>
            </section>

            {/* FAQ Section */}
            <section className="py-16 bg-white dark:bg-card">
                <div className="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
                    <div className="space-y-4">
                        {faqs.length > 0 ? faqs.map((faq, index) => (
                            <div key={index} className="bg-white dark:bg-card rounded-xl shadow-md border border-gray-100 dark:border-white/10 overflow-hidden">
                                <button
                                    onClick={() => toggleFaq(index)}
                                    className="w-full px-8 py-6 text-left flex items-center justify-between hover:bg-gray-50 dark:hover:bg-white/5 transition-all duration-200"
                                >
                                    <span className="text-lg font-semibold text-gray-900 dark:text-slate-100 pr-4">{faq.title}</span>
                                    <div className={`w-8 h-8 rounded-full flex items-center justify-center transition-all duration-200 ${openFaq === index ? 'bg-blue-600 text-white' : 'bg-gray-100 dark:bg-white/5 text-gray-500 dark:text-slate-400'}`}>
                                        {openFaq === index ? (
                                            <ChevronUp className="h-4 w-4" />
                                        ) : (
                                            <ChevronDown className="h-4 w-4" />
                                        )}
                                    </div>
                                </button>
                                {openFaq === index && (
                                    <div className="px-8 pb-6 border-t border-gray-100 dark:border-white/10">
                                        <div className="pt-4">
                                            <p className="text-gray-600 dark:text-slate-300 leading-relaxed text-base">{faq.description}</p>
                                        </div>
                                    </div>
                                )}
                            </div>
                        )) : (
                            <div className="text-center py-12">
                                <HelpCircle className="h-16 w-16 text-gray-300 mx-auto mb-4" />
                                <p className="text-gray-500 dark:text-slate-400 text-lg">{t('No FAQ questions are available at the moment.')}</p>
                            </div>
                        )}
                    </div>
                </div>
            </section>
        </PublicLayout>
    );
}
