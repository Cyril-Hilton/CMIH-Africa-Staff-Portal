<x-app-layout><x-slot name="header"><h1 class="text-2xl font-semibold">Activation imports &amp; export approvals</h1></x-slot>
@include('portal.partials.department-workspace-styles')
<section class="brands-reports ops-reporting space-y-5" data-no-silent>
<nav aria-label="Breadcrumbs"><a class="ops-button" href="{{ route('dashboard',['weekly_department'=>'operations_projects','ops_tab'=>'projects']) }}#staff-weekly-performance">← Operations · Activations</a></nav>
@if(session('status'))<p class="br-status" role="status">{{ session('status') }}</p>@endif
@if($errors->any())<ul class="br-error" role="alert">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@endif
<div class="ops-entry"><h2 class="text-xl font-semibold">Import an activation workbook</h2><p class="br-help">Upload Excel (.xlsx, first worksheet) or CSV. Preview every row, then submit for HOD review. Imports create new pending entries; existing dashboard records are not overwritten.</p><a class="ops-button" download data-no-silent href="{{ route('portal.operations.activation-transfers.template') }}">Download blank Excel template</a>
<form method="POST" enctype="multipart/form-data" action="{{ route('portal.operations.activation-transfers.preview') }}" class="br-filters mt-4" data-no-silent data-no-ajax>@csrf
<label>Workbook<input type="file" name="file" accept=".xlsx,.csv" required></label><label>Default reporting week<input type="date" name="week" required value="{{ old('week',today()->startOfWeek()->toDateString()) }}"></label><label>Dates in the workbook<select name="date_format"><option value="d/m/Y">Day / month / year</option><option value="m/d/Y">Month / day / year</option></select></label><button class="ops-button ops-primary">Preview workbook</button></form></div>
@if($transfer)
<section class="ops-entry"><header class="br-table-heading"><h2>Request #{{ $transfer->id }} · {{ ucfirst($transfer->type) }}</h2><strong>{{ ucfirst($transfer->state) }}</strong></header>
@if($transfer->type==='import')
<p>{{ $transfer->payload['filename'] }} · {{ count($transfer->payload['rows']) }} rows</p>
<div class="br-table-wrap" tabindex="0"><table class="br-table"><thead><tr><th>Workbook row</th><th>Activation</th><th>Client / Project</th><th>Owner</th><th>Reporting week</th><th>Dates / data</th></tr></thead><tbody>@foreach($transfer->payload['rows'] as $row)<tr><td>{{ $row['source_row'] }}</td><td>{{ $row['title'] }}</td><td>{{ $row['client'] }}<br>{{ $row['project'] }}</td><td>{{ \App\Models\User::find($row['owner_id'])?->name }}</td><td>{{ $row['period_start'] }}</td><td><details><summary>Review all values</summary><dl>@foreach($row['data'] as $field=>$value)<dt>{{ \Illuminate\Support\Str::headline($field) }}</dt><dd>{{ $value }}</dd>@endforeach</dl></details></td></tr>@endforeach</tbody></table></div>
@if($transfer->state==='preview'&&$transfer->submitted_by===auth()->id())<form method="POST" action="{{ route('portal.operations.activation-transfers.submit',$transfer) }}" class="mt-4" data-no-silent data-no-ajax>@csrf<input type="hidden" name="revision" value="{{ $transfer->revision }}">@if($transfer->payload['unmapped'])<label class="block mb-3"><input type="checkbox" name="accept_unmapped" value="1" required> I confirm these unsupported columns will not be imported: {{ implode(', ',$transfer->payload['unmapped']) }}</label>@endif<button class="ops-button ops-primary">Submit {{ count($transfer->payload['rows']) }} rows for HOD review</button></form>@endif
@if(in_array($transfer->state,['submitted','approved']))@php
$states=\App\Models\OperationsReportSubmission::whereIn('id',$transfer->payload['submission_ids']??[])->get();
@endphp
<p class="br-status">{{ $states->where('state','published')->count() }} / {{ $states->count() }} rows approved and published.</p><a class="ops-button" href="{{ route('portal.operations',['ops_tab'=>'projects','ops_review'=>0]) }}#operations-reviews">Open {{ $manager?'team':'my' }} entries &amp; reviews</a>@endif
@if(in_array($transfer->state,['submitted','approved']))
@php
$importRows=collect($transfer->payload['rows']);$rangeFrom=$importRows->min('period_start');$rangeTo=$importRows->max('period_end');$owners=$importRows->pluck('owner_id')->unique();
$viewImport=fn($tab)=>route('dashboard',array_filter(['weekly_department'=>'operations_projects','ops_tab'=>$tab,'weekly_from'=>$rangeFrom,'weekly_to'=>$rangeTo,'ops_owner'=>$owners->count()===1?$owners->first():null])).'#staff-weekly-performance';
@endphp
@if($transfer->reviewed_at)<p class="br-status">Import approved by {{ \App\Models\User::find($transfer->reviewed_by)?->name }} · {{ $transfer->reviewed_at->format('d M Y H:i') }}</p>@endif
<p class="br-help">Publication and work status are separate. Only HOD-approved entries appear in the table and overview. These entries cover {{ $rangeFrom }} to {{ $rangeTo }}; the current-week view shows only entries in that week.</p>
@if($manager&&$transfer->state==='submitted'&&$states->where('state','pending')->count())
<form method="POST" action="{{ route('portal.operations.activation-transfers.approve-import',$transfer) }}" data-no-silent data-no-ajax class="mt-4 space-y-3">@csrf
<input type="hidden" name="revision" value="{{ $transfer->revision }}">
<label class="block"><input type="checkbox" name="confirm_reviewed" value="1" required> I have reviewed the imported rows and approve publishing the pending entries.</label>
<button class="ops-button ops-primary">Approve &amp; Publish Import</button>
</form>
@endif
<div class="flex flex-wrap gap-3 mt-4"><a class="ops-button" href="{{ $viewImport('projects') }}">View activations · full imported period</a><a class="ops-button" href="{{ $viewImport('overview') }}">View overview · full imported period</a></div>
@endif
@else
<p>{{ count($transfer->payload['rows']) }} approved activation rows · {{ strtoupper($transfer->format) }} · Frozen snapshot</p><p class="br-help">The data below is the exact file content being approved. Later dashboard changes do not change this request.</p>
<div class="br-table-wrap" tabindex="0"><table class="br-table"><thead><tr>@foreach($transfer->payload['headings'] as $heading)<th>{{ $heading }}</th>@endforeach</tr></thead><tbody>@foreach($transfer->payload['rows'] as $row)<tr>@foreach($row as $value)<td>{{ is_array($value)?json_encode($value):$value }}</td>@endforeach</tr>@endforeach</tbody></table></div>
@if($manager&&$transfer->state==='pending')<form method="POST" action="{{ route('portal.operations.activation-transfers.review',$transfer) }}" class="br-filters mt-4" data-no-silent data-no-ajax>@csrf<input type="hidden" name="revision" value="{{ $transfer->revision }}"><label>Decision<select name="decision"><option value="approve">Approve this export</option><option value="reject">Reject this export</option></select></label><label>Review note<input name="note" maxlength="2000"></label><button class="ops-button ops-primary">Save HOD decision</button></form>@endif
@if($transfer->state==='approved')<p class="br-help">Approved by {{ \App\Models\User::find($transfer->reviewed_by)?->name }} · {{ $transfer->reviewed_at?->format('d M Y H:i') }}</p><a class="ops-button ops-primary" download data-no-silent href="{{ route('portal.operations.activation-transfers.download',$transfer) }}">Download approved {{ strtoupper($transfer->format) }}</a>@endif
@if($transfer->review_note)<p>HOD note: {{ $transfer->review_note }}</p>@endif
@endif
</section>
@endif
<section class="br-table-section"><h2 class="text-xl font-semibold">{{ $manager?'Team requests':'My requests' }}</h2><div class="br-table-wrap"><table class="br-table"><thead><tr><th>Request</th><th>Created</th><th>Submitted by</th><th>Type</th><th>Status</th><th>Rows</th></tr></thead><tbody>@forelse($transfers as $t)<tr><td><a class="ops-button" href="{{ route('portal.operations.activation-transfers.index',['transfer'=>$t->id]) }}">#{{ $t->id }} · Open</a></td><td>{{ $t->created_at->format('d M Y H:i') }}</td><td>{{ \App\Models\User::find($t->submitted_by)?->name }}</td><td>{{ ucfirst($t->type) }}</td><td>{{ ucfirst($t->state) }}</td><td>{{ count($t->payload['rows']) }}</td></tr>@empty<tr><td colspan="6">No import or export requests yet.</td></tr>@endforelse</tbody></table></div>{{ $transfers->links() }}</section>
</section></x-app-layout>
