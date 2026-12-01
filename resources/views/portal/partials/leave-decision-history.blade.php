<section class="rounded-2xl border border-brand-white/15 p-5 space-y-3" aria-label="Leave decision accountability">
<h2 class="text-xl font-semibold">Decisions &amp; balance history</h2>
<p class="text-sm text-brand-ash">Submitted {{ $leave->created_at?->format('d M Y H:i') }} · {{ $leave->workingDays() }} working days. Weekends are excluded. Approval, duty-cover acknowledgement and actual leave dates are separate records.</p>
@if($leave->status==='returned_for_correction' && $leave->latestReviewNote())<p>Correction needed: {{ $leave->latestReviewNote() }}</p>@endif
@forelse($leave->accountabilityEvents as $event)
<article class="border-l border-brand-white/20 pl-4 space-y-1"><p><strong>{{ ucwords(str_replace('_',' ',$event->action)) }}</strong> · {{ $event->actor?->name??'Retained staff account' }} · {{ \Carbon\Carbon::parse($event->created_at)->format('d M Y H:i:s') }}</p>
<p class="text-sm text-brand-ash">{{ $event->before['status']??'New request' }} → {{ $event->after['status']??'Not recorded' }}</p>
@if(in_array($event->action,['returned_for_correction','rejected']))<p class="whitespace-pre-wrap">{{ $event->reason }}</p>@endif
@if(isset($event->after['days_deducted']))<p>{{ $event->after['days_deducted'] }} working days deducted · balance {{ $event->before['balance']??'Not recorded' }} → {{ $event->after['balance']??'Not recorded' }}</p>@endif
</article>
@empty<p class="text-sm text-brand-ash">This earlier request has no recorded decision actor or decision timestamps. Its current status is retained; no historical approvals have been invented.</p>@endforelse
</section>
