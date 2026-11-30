<div x-data data-no-silent>
    <button type="button" @click="$refs.chooser.showModal()" class="rounded-xl bg-brand-red px-4 py-2 text-xs font-bold uppercase tracking-[0.18em] text-white hover:bg-brand-red-dark">+ Add Activity</button>
    <dialog x-ref="chooser" aria-label="Choose Finance entry" class="rounded-2xl border border-slate-500 bg-slate-950 text-white p-6 w-full max-w-xl backdrop:bg-black/60">
        <div class="flex justify-between gap-4 items-center"><h4 class="text-xl font-semibold">Add Finance activity</h4><button type="button" @click="$refs.chooser.close()" aria-label="Close Finance entry chooser">×</button></div>
        <p class="mt-2 text-sm text-slate-300">Choose a table to open a new, empty entry.</p>
        <div class="mt-5 grid gap-3 sm:grid-cols-2">
            @foreach(\App\Services\FinanceDashboard::GROUPS as $tab => $kinds)
                @foreach($kinds as $kind)
                    <a class="rounded-xl border border-sky-300/30 bg-sky-400/10 p-3 font-semibold hover:bg-sky-400/20" href="{{ route('dashboard', array_merge(request()->except(['finance_edit','finance_kind']), ['weekly_department'=>'finance','finance_tab'=>$tab,'finance_kind'=>$kind])) }}#finance-workspace">{{ \App\Services\FinanceDashboard::LABELS[$kind] }}</a>
                @endforeach
            @endforeach
        </div>
        <button type="button" @click="$refs.chooser.close()" class="mt-5 rounded-xl border border-slate-500 px-4 py-2">Cancel</button>
    </dialog>
</div>
