@if(auth()->user()->hasFullHrAccess())
@php
 $officeIds=\App\Models\Asset::where(fn($q)=>$q->where('is_warehouse_tracked',false)->orWhereNull('is_warehouse_tracked'))->pluck('id')->all();
 $officeFacilities=\App\Models\HrRegisterRecord::where('kind','facility')->orderBy('label')->get()->reject(fn($r)=>!empty($r->data['asset_id'])&&in_array((int)$r->data['asset_id'],$officeIds,true));
@endphp
<section class="rounded-xl border border-brand-white/20 p-4 my-4" aria-label="Office facilities inventory">
<h3 class="font-semibold text-lg">Office furniture &amp; equipment · HR Facilities</h3>
<p class="text-sm text-brand-ash">These additional office items are included in the complete Excel and PDF downloads. Linked office assets are counted once.</p>
<a class="underline" href="{{ route('portal.hr-workspace',['hr_tab'=>'facilities']) }}">Manage facilities entries</a>
<div class="overflow-x-auto"><table class="w-full text-sm"><thead><tr><th class="text-left p-2">Item</th><th class="text-left p-2">Category</th><th class="text-left p-2">Quantity</th><th class="text-left p-2">Location</th><th class="text-left p-2">Condition</th></tr></thead><tbody>
@foreach($officeFacilities as $facility)<tr class="border-t border-brand-white/10"><td class="p-2">{{ $facility->data['name']??$facility->label }}</td><td class="p-2">{{ $facility->data['category']??'—' }}</td><td class="p-2">{{ $facility->data['quantity']??'—' }}</td><td class="p-2">{{ $facility->data['location']??'—' }}</td><td class="p-2">{{ $facility->data['condition']??'—' }}</td></tr>@endforeach
</tbody></table></div></section>
@endif
