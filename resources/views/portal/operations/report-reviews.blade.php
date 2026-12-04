<section class="ops-entry" id="operations-reviews" aria-label="Operations submissions and reviews">
    <header class="br-table-heading"><h4>{{ $manager ? 'Team Entries & Reviews' : 'My Entries & Reviews' }}</h4><a class="ops-button" href="{{ $workspaceUrl() }}">Close</a></header>
    <p class="br-help">Pending entries await HOD review. Approved entries appear on the shared dashboard in their reporting period.</p>
    @if($manager)
        @php
        $handoverReviews=\App\Models\OperationsHandover::with(['project.owner','requester','lead'])->whereNotIn('stage',['completed','cancelled'])->whereNotNull('cr_signoff_at')->whereNotNull('ops_signoff_at')->where(function($q){$q->whereNull('handover_approved_at')->orWhereNull('lead_id');})->orderBy('created_at')->get();
        @endphp
        <section class="my-4 rounded-xl border border-orange-300/40 p-4" aria-label="Signed handovers awaiting HOD assignment">
            <h4 class="font-semibold">Signed handovers · review & assign · {{ $handoverReviews->count() }}</h4>
            <p class="br-help">Review both teams’ sign-offs, approve the handover and assign the Operations owner. The handover populates the master task and project tracker. Staff prepare a separate weekly report from that information for HOD review.</p>
            @forelse($handoverReviews as $handover)
                <article class="ops-review p-3"><strong>{{ $handover->project?->project_name }} · {{ $handover->title }}</strong><p>Client Relations: {{ $handover->project?->owner?->name }} · Signed {{ $handover->cr_signoff_at?->format('d M Y H:i') }}<br>Operations signed: {{ $handover->ops_signoff_at?->format('d M Y H:i') }} · HOD approval: {{ $handover->handover_approved_at?->format('d M Y H:i') ?? 'Awaiting HOD approval' }}</p><a class="ops-button ops-primary" href="{{ route('portal.operations.handovers.index',['handover'=>$handover->id]) }}">Review handover & assign owner</a></article>
            @empty<p class="br-help">No signed handovers awaiting HOD action.</p>@endforelse
        </section>
    @endif
    <p class="br-status" role="status">{{ $reviewCounts['pending'] ?? 0 }} awaiting review · {{ $reviewCounts['published'] ?? 0 }} published · {{ $reviewCounts['returned'] ?? 0 }} returned · {{ array_sum($reviewCounts) }} total entries. The total includes published entries and does not decrease when work is approved.</p>
    @if(session('operations_published_submission') && (int)request('ops_review')===(int)session('operations_published_submission'))
        <div class="br-status" role="status"><strong>{{ session('status') }}</strong><p>The table and overview are now set to this entry's reporting week.</p><div class="br-actions mt-3"><a class="ops-button ops-primary" href="{{ $workspaceUrl(['ops_review'=>null,'ops_review_state'=>null]) }}">View published entry in table</a><a class="ops-button" href="{{ $workspaceUrl(['ops_tab'=>'overview','ops_review'=>null,'ops_review_state'=>null]) }}">View overview for this week</a><a class="ops-button" href="{{ $workspaceUrl(['ops_review'=>0,'ops_review_state'=>'pending']) }}">Review remaining pending entries</a></div></div>
    @endif
    <nav class="br-actions my-3" aria-label="Filter submission reviews">
        @foreach(['pending'=>'Pending Review','returned'=>'Returned for Correction','published'=>'Published','all'=>'All Entries · Total'] as $state=>$label)
            <a class="ops-button" href="{{ $workspaceUrl(['ops_review'=>0,'ops_review_state'=>$state]) }}" @if($reviewState === $state) aria-current="page" @endif>
                {{ $label }} · {{ $state === 'all' ? array_sum($reviewCounts) : ($reviewCounts[$state] ?? 0) }}
            </a>
        @endforeach
    </nav>
    @if(session('operations_saved_kind'))
        <div class="br-actions my-3">
            <a class="ops-button ops-primary" href="{{ $workspaceUrl(['ops_add'=>session('operations_saved_kind')]) }}">Add Another Entry</a>
        </div>
    @endif
    @forelse($submissions as $entry)
        @php
            $reviewSource = $reviewSources->get($entry->register_id);
            $reviewVersion = $reviewSource ? \App\Services\OperationsReporting::version($reviewSource) : null;
            $publishedChanged = $reviewVersion && !hash_equals($reviewVersion, $entry->source_version ?? '');
        @endphp
        <details class="ops-review" @if((int) request('ops_review') === $entry->id) open @endif>
            <summary><strong>#{{ $entry->id }} · {{ $entry->payload['title'] }}</strong> <span>{{ $entry->submitter?->name }} · {{ $labels[$entry->kind] }} · {{ $entry->payload['period_start'] }}</span> <span class="br-badge" data-ops-status="{{ $entry->state }}">{{ ucfirst($entry->state) }}</span></summary>
            @if(! empty($entry->payload['data']['collaborator_ids']))
                <div class="my-3"><strong class="mr-2 text-xs">Supporting Staff</strong>@include('portal.operations.collaborator-badges', ['people' => $reviewCollaborators->whereIn('id', $entry->payload['data']['collaborator_ids'])])</div>
            @endif
            @if($publishedChanged && in_array($entry->state, ['pending','returned'], true))
                <aside class="br-correction my-3" role="note">
                    <strong>The published report has changed since this submission.</strong>
                    <p>Compare the latest report below with the submitted details before approving or resubmitting. Approval applies the submitted details to the published report.</p>
                    <details class="ops-review">
                        <summary>Latest Published Report</summary>
                        <strong>{{ $reviewSource->title }}</strong>
                        @include('portal.operations.report-fields', ['detailFields' => array_intersect_key($reviewSource->data ?? [], $safeFields($entry->kind)) + ['client'=>$reviewSource->client, 'project'=>$reviewSource->project, 'status'=>$editStatus($reviewSource->status)]])
                    </details>
                </aside>
            @endif
            @if(filled($entry->review_note))<p class="br-correction">{{ $entry->review_note }}</p>@endif
            @if(in_array($entry->state,['pending','returned'],true) && $entry->submitted_by === auth()->id() && !$manager)
                @include('portal.operations.report-form', ['formKind' => $entry->kind, 'formRecord' => null, 'formSubmission' => $entry])
            @else
                @include('portal.operations.report-fields', ['detailFields' => array_intersect_key($entry->payload['data'], $safeFields($entry->kind)) + ['client' => $entry->payload['client'], 'project' => $entry->payload['project'], 'status' => $editStatus($entry->payload['status'])]])
            @endif
            @if($manager && $entry->state === 'pending')
                <details class="ops-review"><summary>Edit &amp; Publish</summary>
                    @include('portal.operations.report-form', ['formKind' => $entry->kind, 'formRecord' => null, 'formSubmission' => $entry])
                </details>
                <form method="post" class="ops-form" action="{{ route('portal.operations.reporting.review', $entry) }}" data-no-ajax>
                    @csrf
                    <input type="hidden" name="revision" value="{{ $entry->revision }}">
                    @if($publishedChanged)
                        <input type="hidden" name="source_version" value="{{ $reviewVersion }}">
                        <label class="ops-narrative flex items-start gap-2">
                            <input type="checkbox" name="confirm_updated_report" value="1" class="!h-4 !w-4 !min-h-0">
                            <span>I reviewed this submission against the latest published report.</span>
                        </label>
                    @endif
                    <label class="ops-narrative">Correction note <small>(required when returning)</small><textarea rows="2" name="note" maxlength="3000"></textarea></label>
                    <div class="br-actions ops-narrative"><button name="decision" value="approve" class="ops-button ops-primary">Approve &amp; Publish</button><button name="decision" value="return" class="ops-button">Return for Correction</button></div>
                </form>
            @endif
        </details>
    @empty
        <p class="br-empty">No {{ $reviewState === 'all' ? 'saved' : $reviewState }} submissions to show.</p>
    @endforelse
    @include('portal.operations.report-pagination', ['page' => $submissions, 'paginationLabel' => 'Report reviews'])
</section>
