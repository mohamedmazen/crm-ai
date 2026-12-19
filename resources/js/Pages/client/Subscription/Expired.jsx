import { Head, Link, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Clock, CreditCard, Globe, LifeBuoy, LogOut, Moon, ShieldAlert, Sun } from 'lucide-react';
import ApplicationLogo from '@/Components/ApplicationLogo';
import { useBranding } from '@/hooks/useBranding';
import { useLocale } from '@/hooks/useLocale';
import { useTheme } from '@/context/ThemeContext';

export default function Expired({ expiredPlan = {}, supportEmail = '', canManageBilling = true }) {
    const { t } = useTranslation();
    const { appName } = useBranding();
    const { theme, setTheme } = useTheme();
    const { locale, setLocale } = useLocale();
    const page = usePage();
    const impersonating = Boolean(page.props.impersonating);
    const supportedLocales = page.props.supportedLocales ?? { en: 'English', ar: 'العربية' };

    const endedDate = expiredPlan?.ended_at
        ? new Date(expiredPlan.ended_at).toLocaleDateString(locale === 'ar' ? 'ar-EG' : 'en-US', {
            year: 'numeric',
            month: 'long',
            day: 'numeric',
        })
        : null;

    const toggleLocale = () => {
        const codes = Object.keys(supportedLocales);
        if (codes.length < 2) return;
        const next = codes[(codes.indexOf(locale) + 1) % codes.length];
        setLocale(next);
    };

    return (
        <div className="min-h-screen flex flex-col bg-surface dark:bg-espresso-canvas text-neutral-900 dark:text-[#FAF9F9]">
            <Head title={t('subscription_expired.title')} />

            {impersonating && (
                <div className="bg-brand-600 text-on-brand px-4 py-2 text-center text-xs font-semibold flex items-center justify-center gap-3">
                    <span>{t('subscription_expired.impersonating_notice')}</span>
                    <Link
                        href={route('admin.impersonation.stop')}
                        method="post"
                        as="button"
                        className="underline hover:no-underline font-bold"
                    >
                        {t('subscription_expired.return_to_admin')}
                    </Link>
                </div>
            )}

            {/* Top bar */}
            <header className="border-b border-neutral-200 dark:border-[#F9A61A]/20 bg-white/80 dark:bg-espresso-canvas/90 backdrop-blur">
                <div className="max-w-5xl mx-auto px-4 sm:px-6 h-16 flex items-center justify-between gap-4">
                    <ApplicationLogo className="h-8 max-w-[160px]" alt={appName} />

                    <div className="flex items-center gap-2">
                        <button
                            type="button"
                            onClick={() => setTheme(theme === 'dark' ? 'light' : 'dark')}
                            className="inline-flex h-9 w-9 items-center justify-center rounded-soft border border-neutral-200 dark:border-[#F9A61A]/25 text-neutral-600 dark:text-[#D1D5DB] hover:bg-neutral-100 dark:hover:bg-white/5 transition"
                            aria-label={t('topbar.switch_theme')}
                        >
                            {theme === 'dark' ? <Sun className="h-4 w-4" /> : <Moon className="h-4 w-4" />}
                        </button>

                        {Object.keys(supportedLocales).length > 1 && (
                            <button
                                type="button"
                                onClick={toggleLocale}
                                className="inline-flex items-center gap-1.5 rounded-soft border border-neutral-200 dark:border-[#F9A61A]/25 px-3 py-1.5 text-xs font-semibold text-neutral-700 dark:text-[#FAF9F9] hover:bg-neutral-100 dark:hover:bg-white/5 transition"
                            >
                                <Globe className="h-3.5 w-3.5" />
                                <span>{locale.toUpperCase()}</span>
                            </button>
                        )}

                        <Link
                            href={route('logout')}
                            method="post"
                            as="button"
                            className="inline-flex items-center gap-1.5 rounded-soft border border-neutral-200 dark:border-[#F9A61A]/25 px-3 py-1.5 text-xs font-semibold text-neutral-700 dark:text-[#FAF9F9] hover:bg-neutral-100 dark:hover:bg-white/5 transition"
                        >
                            <LogOut className="h-3.5 w-3.5" />
                            <span>{t('nav.sign_out')}</span>
                        </Link>
                    </div>
                </div>
            </header>

            {/* Centered lockout card */}
            <main className="flex-1 flex items-center justify-center px-4 py-12">
                <div className="w-full max-w-lg rounded-2xl border border-neutral-200 dark:border-[#F9A61A]/25 bg-white dark:bg-espresso-card-top shadow-soft-lg overflow-hidden">
                    <div className="h-1.5 w-full brand-accent-bar" />

                    <div className="p-8 sm:p-10 text-center space-y-6">
                        <div className="mx-auto flex h-16 w-16 items-center justify-center rounded-2xl bg-coral-50 text-coral-600 dark:bg-coral-950/50 dark:text-coral-400 border border-coral-200/70 dark:border-coral-800/50">
                            <ShieldAlert className="h-8 w-8" />
                        </div>

                        <div className="space-y-2">
                            <h1 className="text-2xl font-bold tracking-tight text-neutral-900 dark:text-white">
                                {t('subscription_expired.title')}
                            </h1>
                            <p className="text-sm text-neutral-600 dark:text-[#D1D5DB] leading-relaxed">
                                {expiredPlan?.name
                                    ? t('subscription_expired.subtitle_with_plan', { plan: expiredPlan.name })
                                    : t('subscription_expired.subtitle')}
                            </p>
                        </div>

                        {endedDate && (
                            <div className="inline-flex items-center gap-2 rounded-full border border-neutral-200 dark:border-[#F9A61A]/25 bg-neutral-50 dark:bg-espresso-surface px-4 py-1.5 text-xs font-medium text-neutral-600 dark:text-[#D1D5DB]">
                                <Clock className="h-3.5 w-3.5 text-brand-600 dark:text-brand-400" />
                                <span>{t('subscription_expired.ended_on', { date: endedDate })}</span>
                            </div>
                        )}

                        <div className="rounded-xl border border-neutral-200/80 dark:border-[#F9A61A]/15 bg-neutral-50/70 dark:bg-espresso-surface p-4 text-start text-xs text-neutral-600 dark:text-[#D1D5DB] space-y-1.5">
                            <p className="font-semibold text-neutral-800 dark:text-[#FAF9F9]">
                                {t('subscription_expired.what_happens_title')}
                            </p>
                            <p>{t('subscription_expired.what_happens_desc')}</p>
                        </div>

                        {canManageBilling ? (
                            <div className="flex flex-col sm:flex-row items-center justify-center gap-3 pt-2">
                                <Link
                                    href={route('client.pricing')}
                                    className="brand-btn-gold inline-flex w-full sm:w-auto items-center justify-center gap-2 rounded-full px-6 py-3 text-sm font-bold"
                                >
                                    <CreditCard className="h-4 w-4" />
                                    <span>{t('subscription_expired.choose_plan')}</span>
                                </Link>
                                <Link
                                    href={route('client.support.index')}
                                    className="inline-flex w-full sm:w-auto items-center justify-center gap-2 rounded-full border border-neutral-300 dark:border-[#F9A61A]/40 px-6 py-3 text-sm font-semibold text-neutral-700 dark:text-[#F9A61A] hover:bg-neutral-50 dark:hover:bg-[#F9A61A]/10 transition"
                                >
                                    <LifeBuoy className="h-4 w-4" />
                                    <span>{t('subscription_expired.contact_support')}</span>
                                </Link>
                            </div>
                        ) : (
                            <div className="space-y-3 pt-2">
                                <p className="text-xs font-medium text-neutral-500 dark:text-[#BEC1C3]">
                                    {t('subscription_expired.ask_admin')}
                                </p>
                                {supportEmail && (
                                    <a
                                        href={`mailto:${supportEmail}`}
                                        className="inline-flex items-center gap-2 rounded-full border border-neutral-300 dark:border-[#F9A61A]/40 px-5 py-2.5 text-xs font-semibold text-neutral-700 dark:text-[#F9A61A] hover:bg-neutral-50 dark:hover:bg-[#F9A61A]/10 transition"
                                    >
                                        <LifeBuoy className="h-3.5 w-3.5" />
                                        <span>{supportEmail}</span>
                                    </a>
                                )}
                            </div>
                        )}
                    </div>
                </div>
            </main>
        </div>
    );
}
