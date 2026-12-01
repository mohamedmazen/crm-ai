<?php

namespace App\Modules\Leads\Services;

use App\Modules\Leads\Models\Lead;
use App\Modules\Leads\Models\LeadAssignmentConfig;
use App\Modules\Sales\Services\LeadAutoCaptureService;
use App\Modules\Shared\Models\Contact;

/**
 * Converts address-book contacts into sales leads.
 *
 * The heavy lifting (identity mapping, duplicate detection, linking the
 * contact back to the lead) lives in {@see LeadAutoCaptureService}; this
 * service adds the pipeline/stage choice the contacts screen offers and
 * applies the pipeline's assignment routing to new leads.
 */
class ContactLeadConversionService
{
    /** Follow the pipeline's saved Lead Routing mode. */
    public const DISTRIBUTION_ROUTING = 'routing';

    /** Even split across the team for this run, regardless of Lead Routing. */
    public const DISTRIBUTION_ROUND_ROBIN = 'round_robin';

    /** Create the leads without an owner. */
    public const DISTRIBUTION_NONE = 'none';

    public function __construct(
        private readonly LeadAutoCaptureService $capture,
        private readonly LeadAssignmentService $assignment,
        private readonly PipelineManager $pipelines,
    ) {}

    /**
     * Convert one contact and optionally distribute the new lead.
     *
     * @return array{lead: Lead, created: bool, assigned: bool, assignee_id: int|null}
     */
    public function convert(
        int $workspaceId,
        Contact $contact,
        ?int $pipelineId = null,
        ?int $stageId = null,
        bool $notify = true,
        string $distribution = self::DISTRIBUTION_ROUTING,
    ): array {
        $lead = $this->capture->captureFromContact(
            $workspaceId,
            $contact,
            null,
            $pipelineId,
            $stageId,
        );

        $created = (bool) $lead->wasRecentlyCreated;

        // Only route leads this call created: an already-linked lead keeps the
        // owner its team assigned, and bulk conversions suppress the per-lead
        // notifications.
        if ($created && $lead->assigned_user_id === null && $distribution !== self::DISTRIBUTION_NONE) {
            $distribution === self::DISTRIBUTION_ROUND_ROBIN
                ? $this->assignment->roundRobinAssign($lead, $notify)
                : $this->assignment->autoAssign($lead, $notify);
        }

        return [
            'lead' => $lead,
            'created' => $created,
            'assigned' => $lead->assigned_user_id !== null,
            // Only owners added by this call, so a bulk summary never re-notifies
            // a rep about leads they already had.
            'assignee_id' => $created ? $lead->assigned_user_id : null,
        ];
    }

    /**
     * Selectable pipelines for the conversion dialog.
     *
     * @return array{pipelines: array<int, array{id: int, name: string, is_default: bool, assignment_mode: string}>, stages: array<int, array{id: int, pipeline_id: int, name: string}>}
     */
    public function optionsFor(int $workspaceId): array
    {
        $pipelines = $this->pipelines->pipelinesFor($workspaceId);

        // Seeding stages here keeps the dialog usable in a workspace that has
        // never opened the leads board: without this, a fresh pipeline has no
        // selectable stage and the convert button would stay disabled.
        $stages = $pipelines->flatMap(
            fn ($pipeline) => $this->pipelines->stagesFor($workspaceId, $pipeline->id),
        );

        $modes = LeadAssignmentConfig::whereIn('pipeline_id', $pipelines->pluck('id'))
            ->pluck('mode', 'pipeline_id');

        return [
            'pipelines' => $pipelines->map(fn ($pipeline) => [
                'id' => (int) $pipeline->id,
                'name' => $pipeline->name,
                'is_default' => (bool) $pipeline->is_default,
                'assignment_mode' => $modes[$pipeline->id] ?? LeadAssignmentConfig::MODE_MANUAL,
            ])->values()->all(),
            'stages' => $stages->map(fn ($stage) => [
                'id' => (int) $stage->id,
                'pipeline_id' => (int) $stage->pipeline_id,
                'name' => $stage->name,
            ])->values()->all(),
        ];
    }
}
