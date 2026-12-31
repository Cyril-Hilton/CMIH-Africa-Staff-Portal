@if(auth()->user()->hasFullHrAccess())
 <nav class="flex flex-wrap gap-3 my-4" aria-label="Office asset downloads">
 <a class="hr-report-control" data-no-asset-async href="{{ route('portal.assets') }}">Office Asset Manager</a>
 <a class="hr-report-control" data-no-asset-async href="{{ route('portal.export',['table'=>'assets','format'=>'xlsx']) }}">Download All Office Assets · Excel</a>
 <a class="hr-report-control" data-no-asset-async href="{{ route('portal.export',['table'=>'assets','format'=>'pdf']) }}">Download All Office Assets · PDF</a>
 </nav>
@endif
