<form method="post" class="ops-form" action="{{ route('portal.operations.reporting.save') }}" data-no-ajax data-no-silent>
@csrf
<input type="hidden" name="kind" value="activation">
<input type="hidden" name="module_entry" value="{{ $modules ? 1 : 0 }}">
@if($submission)
<input type="hidden" name="submission" value="{{ $submission->id }}"><input type="hidden" name="revision" value="{{ $submission->revision }}">
@if(isset($reviewSource) && $reviewSource)<input type="hidden" name="source_version" value="{{ \App\Services\OperationsReporting::version($reviewSource) }}">@endif
@elseif($formRecord)
<input type="hidden" name="source" value="{{ $formRecord->id }}"><input type="hidden" name="source_version" value="{{ \App\Services\OperationsReporting::version($formRecord) }}">
@endif
@if($selectedMaster)<input type="hidden" name="crm_project_id" value="{{ $selectedMaster->id }}">@endif
@if($fromHandover)<input type="hidden" name="handover_id" value="{{ $values['operations_handover_id'] }}">@endif
<input type="hidden" name="week" value="{{ $previous('week',$week) }}">
<p class="br-help ops-narrative">Reporting week: {{ \Carbon\Carbon::parse($week)->format('d M Y') }}. Staff changes are submitted for HOD review before publication.</p>
@foreach(['brand'=>'Brand','location'=>'Location','outlet'=>'Outlet'] as $field=>$label)
<label>{{ $label }}<input name="data[{{ $field }}]" maxlength="2000" value="{{ $previous('data.'.$field,strip_tags($values[$field]??'')) }}"></label>
@endforeach
<label>Client<input name="client" maxlength="255" value="{{ $previous('client',$payload['client']??$formRecord?->client) }}" @readonly($fromHandover)></label>
<label>Activation / Project<input name="title" required maxlength="255" value="{{ $previous('title',$payload['title']??$formRecord?->title) }}"></label>
@foreach(['starts_on'=>'Start Date','ends_on'=>'End Date'] as $field=>$label)
<label>{{ $label }}<input type="date" name="data[{{ $field }}]" value="{{ $previous('data.'.$field,$values[$field]??'') }}"></label>
@endforeach
<label>Duration (Days)<input type="number" min="1" step="1" name="data[duration_days]" value="{{ $previous('data.duration_days',$values['duration_days']??'') }}"><small>Calculated from start and end dates when both are recorded.</small></label>
<label>Project Lead<input name="data[source_project_lead]" maxlength="2000" value="{{ $previous('data.source_project_lead',strip_tags($values['source_project_lead']??$teamStaff->firstWhere('id',$selectedOwner)?->name??'')) }}"></label>
<label>Report Shared<select name="data[report_shared]"><option value="">Choose…</option>@foreach(['Yes','No'] as $option)<option @selected($previous('data.report_shared',$values['report_shared']??(!empty($values['report_shared_on'])?'Yes':(isset($values['import_report_shared'])?($values['import_report_shared']?'Yes':'No'):'')))===$option)>{{ $option }}</option>@endforeach</select></label>
<label>Status<select name="status" required>@foreach(['in_progress'=>'In progress','completed'=>'Complete','planned'=>'Pending'] as $key=>$label)<option value="{{ $key }}" @selected($selectedStatus===$key)>{{ $label }}</option>@endforeach
@if(!in_array($selectedStatus,['in_progress','completed','planned']))<option value="{{ $selectedStatus }}" selected>{{ $states[$selectedStatus]??$selectedStatus }} (existing)</option>@endif
</select></label>
<label class="ops-narrative">Remarks<textarea class="wysiwyg-editor" rows="3" name="data[remarks]">{{ $previous('data.remarks',$values['remarks']??'') }}</textarea></label>
<div class="br-actions ops-narrative"><button type="submit" class="ops-button ops-primary">{{ $manager?'Publish Report':($submission?'Resubmit for Review':'Submit for Review') }}</button></div>
</form>
