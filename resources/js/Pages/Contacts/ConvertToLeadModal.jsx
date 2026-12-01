import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { UserPlus } from 'lucide-react';
import Modal from '@/Components/ui/Modal';
import Button from '@/Components/ui/Button';

/**
 * Shared pipeline/stage picker for turning contacts into leads.
 *
 * Presentational only: the parent owns the request and its processing state so
 * the index (bulk, including "all filtered") and the contact page (single) can
 * share the same dialog.
 */
export default function ConvertToLeadModal({
    open,
    selectedCount = 0,
    total = 0,
    pipelines = [],
    stages = [],
    allowAll = false,
    defaultAll = false,
    processing = false,
    onClose,
    onApply,
}) {
    const { t } = useTranslation();
    const [pipelineId, setPipelineId] = useState('');
    const [stageId, setStageId] = useState('');
    const [distribution, setDistribution] = useState('routing');
    const [convertAll, setConvertAll] = useState(false);

    useEffect(() => {
        if (!open) return;

        const preferred = pipelines.find(p => p.is_default) ?? pipelines[0];
        setPipelineId(preferred ? String(preferred.id) : '');
        // Manual routing would leave every new lead ownerless, which defeats
        // the point of a bulk distribution; offer an even split by default.
        setDistribution(preferred && preferred.assignment_mode !== 'manual' ? 'routing' : 'round_robin');
        setConvertAll(defaultAll);
    }, [open, pipelines, defaultAll]);

    useEffect(() => {
        if (!open) return;

        const first = stages.find(s => String(s.pipeline_id) === String(pipelineId));
        setStageId(first ? String(first.id) : '');
    }, [open, pipelineId, stages]);

    const pipelineStages = stages.filter(s => String(s.pipeline_id) === String(pipelineId));
    const scopeCount = convertAll ? total : selectedCount;
    const canSubmit = pipelineId !== '' && stageId !== '' && !processing && scopeCount > 0;

    const submit = (e) => {
        e.preventDefault();
        if (!canSubmit) return;

        onApply({
            pipeline_id: Number(pipelineId),
            stage_id: Number(stageId),
            distribution,
            all: allowAll && convertAll,
        });
    };

    return (
        <Modal show={open} onClose={onClose} closeable={!processing} maxWidth="md">
            <form onSubmit={submit}>
                <Modal.Header
                    title={t('contacts_page.convert_title', { count: scopeCount })}
                    onClose={processing ? undefined : onClose}
                />

                <Modal.Body className="space-y-4">
                    <p className="text-sm text-neutral-600 dark:text-neutral-400">
                        {t('contacts_page.convert_intro')}
                    </p>

                    {pipelines.length === 0 ? (
                        <p className="rounded-soft bg-neutral-50 px-3 py-2 text-sm text-neutral-600 dark:bg-neutral-800/60 dark:text-neutral-400">
                            {t('contacts_page.convert_no_pipelines')}
                        </p>
                    ) : (
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label className="mb-1 block text-xs font-medium text-neutral-500 dark:text-neutral-400" htmlFor="convert-pipeline">
                                    {t('contacts_page.convert_pipeline')}
                                </label>
                                <select
                                    id="convert-pipeline"
                                    value={pipelineId}
                                    onChange={e => setPipelineId(e.target.value)}
                                    className="w-full rounded-soft border border-neutral-300 bg-white px-3 py-2 text-sm text-neutral-900 focus:outline-none focus:ring-2 focus:ring-brand-500 dark:border-neutral-600 dark:bg-neutral-800 dark:text-neutral-100"
                                >
                                    {pipelines.map(pipeline => (
                                        <option key={pipeline.id} value={pipeline.id}>{pipeline.name}</option>
                                    ))}
                                </select>
                            </div>

                            <div>
                                <label className="mb-1 block text-xs font-medium text-neutral-500 dark:text-neutral-400" htmlFor="convert-stage">
                                    {t('contacts_page.convert_stage')}
                                </label>
                                <select
                                    id="convert-stage"
                                    value={stageId}
                                    onChange={e => setStageId(e.target.value)}
                                    className="w-full rounded-soft border border-neutral-300 bg-white px-3 py-2 text-sm text-neutral-900 focus:outline-none focus:ring-2 focus:ring-brand-500 dark:border-neutral-600 dark:bg-neutral-800 dark:text-neutral-100"
                                >
                                    {pipelineStages.map(stage => (
                                        <option key={stage.id} value={stage.id}>{stage.name}</option>
                                    ))}
                                </select>
                            </div>
                        </div>
                    )}

                    {pipelines.length > 0 && (
                        <div>
                            <label className="mb-1 block text-xs font-medium text-neutral-500 dark:text-neutral-400" htmlFor="convert-distribution">
                                {t('contacts_page.convert_distribution')}
                            </label>
                            <select
                                id="convert-distribution"
                                value={distribution}
                                onChange={e => setDistribution(e.target.value)}
                                className="w-full rounded-soft border border-neutral-300 bg-white px-3 py-2 text-sm text-neutral-900 focus:outline-none focus:ring-2 focus:ring-brand-500 dark:border-neutral-600 dark:bg-neutral-800 dark:text-neutral-100"
                            >
                                <option value="routing">{t('contacts_page.convert_distribution_routing')}</option>
                                <option value="round_robin">{t('contacts_page.convert_distribution_round_robin')}</option>
                                <option value="none">{t('contacts_page.convert_distribution_none')}</option>
                            </select>
                        </div>
                    )}

                    {allowAll && (
                        <label className="flex items-start gap-2.5 rounded-soft border border-neutral-200 px-3 py-2.5 text-sm dark:border-neutral-700">
                            <input
                                type="checkbox"
                                checked={convertAll}
                                onChange={e => setConvertAll(e.target.checked)}
                                className="mt-0.5 rounded"
                            />
                            <span>
                                <span className="font-medium text-neutral-800 dark:text-neutral-200">
                                    {t('contacts_page.convert_all', { count: total })}
                                </span>
                                <span className="mt-0.5 block text-xs text-neutral-500 dark:text-neutral-400">
                                    {t('contacts_page.convert_all_hint')}
                                </span>
                            </span>
                        </label>
                    )}

                    {!allowAll && selectedCount === 0 && (
                        <p className="rounded-soft bg-amber-50 px-3 py-2 text-sm text-amber-800 dark:bg-amber-900/20 dark:text-amber-200">
                            {t('contacts_page.convert_select_first')}
                        </p>
                    )}

                    <p className="flex items-start gap-2 rounded-soft bg-brand-50/70 px-3 py-2 text-xs text-brand-800 dark:bg-brand-900/20 dark:text-brand-200">
                        <UserPlus className="mt-0.5 h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                        {t('contacts_page.convert_hint')}
                    </p>
                </Modal.Body>

                <Modal.Footer>
                    <Button variant="secondary" type="button" onClick={onClose} disabled={processing}>
                        {t('common.cancel')}
                    </Button>
                    <Button type="submit" disabled={!canSubmit}>
                        {processing ? t('common.saving') : t('contacts_page.convert_confirm', { count: scopeCount })}
                    </Button>
                </Modal.Footer>
            </form>
        </Modal>
    );
}
