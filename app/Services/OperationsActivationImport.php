<?php
namespace App\Services;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
class OperationsActivationImport {
 private bool $dates1904=false;
 public function trackerColumns():array{return ['brand'=>'Brand','client'=>'Client','location'=>'Location','outlet'=>'Outlet','title'=>'Activation / Project','starts_on'=>'Start Date','ends_on'=>'End Date','duration_days'=>'Duration (Days)','source_project_lead'=>'Project Lead','report_shared'=>'Report Shared','status'=>'Status','remarks'=>'Remarks'];}
 public function columns():array{return $this->trackerColumns()+['project'=>'Project','owner'=>'Record owner','week'=>'Reporting week']+collect(OperationsReporting::fields('activation',false))->mapWithKeys(fn($type,$key)=>[$key=>str($key)->headline()->toString()])->all();}
 public function parse(string $path,string $extension,User $actor,string $week,string $dateFormat='d/m/Y'):array {
  $this->dates1904=false;
  if($extension==='xlsx'){$z=new \ZipArchive;if($z->open($path)===true){$meta=$z->getFromName('xl/workbook.xml');$this->dates1904=(bool)preg_match('/date1904=[\"\'](?:1|true)[\"\']/i',$meta?:'');$z->close();}}
  try{$csv=$extension==='csv'?file_get_contents($path):app(BrandedSpreadsheet::class)->csvForImport($path);}catch(\Throwable $e){throw ValidationException::withMessages(['file'=>'Cannot read this workbook. Use a values-only .xlsx file or CSV. '.$e->getMessage()]);}
  if(strlen($csv)>20*1024*1024)throw ValidationException::withMessages(['file'=>'The worksheet is too large. Split the workbook into smaller files.']);
  $handle=fopen('php://temp','w+');fwrite($handle,preg_replace('/^\xEF\xBB\xBF/','',$csv));rewind($handle);$headers=fgetcsv($handle,0,',','"','');if(!$headers)throw ValidationException::withMessages(['file'=>'The file is empty.']);
  $normal=fn($v)=>trim(preg_replace('/[^a-z0-9]+/',' ',strtolower(trim($v))));$aliases=[];foreach($this->columns() as $key=>$label){$aliases[$normal($key)]=$key;$aliases[$normal($label)]=$key;}
  $aliases+=['activation'=>'title','activity'=>'title','activation name'=>'title','name'=>'title','project lead'=>'source_project_lead','activation project'=>'title','duration days'=>'duration_days','duration day'=>'duration_days','report shared'=>'report_shared','report pending'=>'report_pending','account lead'=>'owner','owner id'=>'owner','period start'=>'week','week start'=>'week','reporting period'=>'week','activation date'=>'starts_on','start date'=>'starts_on','end date'=>'ends_on','activation status'=>'activation_status'];
  $mapped=array_map(fn($h)=>$aliases[$normal($h)]??null,$headers);if(!in_array('title',$mapped,true))throw ValidationException::withMessages(['file'=>'Include an Activation, Activation Name or Activity column. Download the template for supported headings.']);
  $known=array_filter($mapped);if(count($known)!==count(array_unique($known)))throw ValidationException::withMessages(['file'=>'Two columns map to the same field. Keep one column for each field.']);
  $people=User::internalStaff()->where('status','active')->whereIn('department',User::departmentAliases('operations_projects'))->get();$rows=[];$errors=[];$number=1;$schema=OperationsReporting::fields('activation',false)+['report_pending'=>'text'];
  $defaultWeek=Carbon::parse($week)->startOfWeek();
  while(($cells=fgetcsv($handle,0,',','"',''))!==false){$number++;if(!array_filter($cells,fn($v)=>trim((string)$v)!==''))continue;if(count($rows)>=500)throw ValidationException::withMessages(['file'=>'Import at most 500 rows per workbook.']);
   $raw=[];foreach($mapped as $i=>$key)if($key)$raw[$key]=trim((string)($cells[$i]??''));
   try{$owner=trim($raw['owner']??'');$person=$owner===''?($people->firstWhere('id',$actor->id)??$people->first(fn($p)=>OperationsReporting::manager($p))??$people->first()):$people->first(fn($p)=>ctype_digit($owner)?$p->id===(int)$owner:mb_strtolower($p->name)===mb_strtolower($owner));if(!$person||!$people->contains('id',$person->id))throw new \RuntimeException('Choose an active Operations owner by full name or ID.');
    if(!OperationsReporting::manager($actor)&&$person->id!==$actor->id)throw new \RuntimeException('Staff imports must use your own Operations owner. Ask the HOD to import assignments for other owners.');
    $period=empty($raw['week'])?$defaultWeek->copy():Carbon::parse($this->date($raw['week'],$dateFormat,'Reporting week'))->startOfWeek();$data=[];
    foreach($schema as $key=>$type)if(isset($raw[$key])&&$raw[$key]!=='')$data[$key]=$type==='date'?$this->date($raw[$key],$dateFormat,$this->columns()[$key]??str($key)->headline()):$raw[$key];
    foreach($schema as $key=>$type){if(isset($data[$key])&&in_array($type,['number','money'])){if(!is_numeric($data[$key])||$data[$key]<0||$data[$key]>99999999999999)throw new \RuntimeException(str($key)->headline().' must be a non-negative number.');$data[$key]=(float)$data[$key];}}
    foreach(config('operations_tracker.options') as $key=>$options)if(isset($data[$key])&&in_array($key,array_keys($schema))){$match=collect($options)->first(fn($v)=>strtolower($v)===strtolower($data[$key]));if(!$match)throw new \RuntimeException('Invalid '.str($key)->headline().'.');$data[$key]=$match;}
    if(isset($data['starts_on'],$data['ends_on'])&&$data['ends_on']<$data['starts_on'])throw new \RuntimeException('End date precedes start date.');
    $state=strtolower(($raw['status']??'')?:'planned');$state=['upcoming'=>'planned','ongoing'=>'in_progress','in progress'=>'in_progress','on hold'=>'on_hold','complete'=>'completed','pending'=>'planned'][$state]??$state;if(!array_key_exists($state,OperationsReporting::STATUSES))throw new \RuntimeException('Invalid status.');
    if(isset($data['duration_days'])&&floor($data['duration_days'])!=$data['duration_days'])throw new \RuntimeException('Duration must be a whole number of days.');
    if(isset($data['starts_on'],$data['ends_on'],$data['duration_days'])&&(int)$data['duration_days']!==(int)Carbon::parse($data['starts_on'])->diffInDays(Carbon::parse($data['ends_on']))+1)throw new \RuntimeException('Duration does not match the inclusive start and end dates.');
    if(!isset($data['activation_status'])){$label=['planned'=>'Upcoming','in_progress'=>'Ongoing','completed'=>'Completed','on_hold'=>'On Hold','cancelled'=>'Cancelled'][$state]??null;if($label)$data['activation_status']=$label;}
    $v=Validator::make($raw,['title'=>'required|string|max:255','client'=>'nullable|string|max:255','project'=>'nullable|string|max:255'])->validate();
    foreach($data as $key=>$value)if(is_string($value)&&mb_strlen($value)>6000)throw new \RuntimeException(str($key)->headline().' is too long.');
    $rows[]=['title'=>$v['title'],'client'=>$v['client']??null,'project'=>$v['project']??null,'owner_id'=>$person->id,'period_start'=>$period->toDateString(),'period_end'=>$period->copy()->endOfWeek()->toDateString(),'status'=>$state,'evidence_url'=>null,'data'=>$data,'source_row'=>$number];
   }catch(\Throwable $e){$errors[]='Row '.$number.': '.$e->getMessage();if(count($errors)>=20)break;}
  }fclose($handle);if($errors)throw ValidationException::withMessages(['file'=>implode(' ', $errors)]);if(!$rows)throw ValidationException::withMessages(['file'=>'No activation rows were found.']);
  return ['rows'=>$rows,'unmapped'=>array_values(array_filter($headers,fn($h,$i)=>$mapped[$i]===null,ARRAY_FILTER_USE_BOTH))];
 }
 private function date(string $value,string $format,string $field):string {
  $value=trim(preg_replace('/[\x{00A0}\x{202F}]/u',' ',$value));
  $invalid=fn()=>new \RuntimeException($field.' "'.mb_substr($value,0,100).'" is not a valid date. Use YYYY-MM-DD, a date such as 30 Nov 2026, or '.($format==='m/d/Y'?'month/day/year':'day/month/year').'. For numeric dates, check the workbook date-format selection.');
  if(is_numeric($value)){
   $serial=(float)$value;if(!is_finite($serial)||$serial<($this->dates1904?0:1)||$serial>100000)throw $invalid();$days=(int)$serial;
   // Excel's 1900 calendar includes a fictitious 29 February; do not invent it.
   if(!$this->dates1904&&$days===60)throw $invalid();
   return ($this->dates1904?Carbon::create(1904,1,1):Carbon::create(1899,12,$days<60?31:30))->addDays($days)->toDateString();
  }
  $year=$month=$day=null;
  if(preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})(?:[T ](?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d(?:\.\d+)?)?(?:Z|[+-](?:[01]\d|2[0-3]):?[0-5]\d)?)?$/i',$value,$m)){
   [$year,$month,$day]=[(int)$m[1],(int)$m[2],(int)$m[3]];
  }elseif(preg_match('/^(\d{1,2})([\/.-])(\d{1,2})\2(\d{4}|\d{2})$/',$value,$m)){
   $year=(int)$m[4];[$day,$month]=$format==='m/d/Y'?[(int)$m[3],(int)$m[1]]:[(int)$m[1],(int)$m[3]];
  }else{
   $months=['jan'=>1,'feb'=>2,'mar'=>3,'apr'=>4,'may'=>5,'jun'=>6,'jul'=>7,'aug'=>8,'sep'=>9,'oct'=>10,'nov'=>11,'dec'=>12,'january'=>1,'february'=>2,'march'=>3,'april'=>4,'june'=>6,'july'=>7,'august'=>8,'september'=>9,'october'=>10,'november'=>11,'december'=>12];
   $named=strtolower(preg_replace('/(?<=\d)(st|nd|rd|th)\b/i','',$value));
   if(preg_match('/^(\d{1,2})[ -]+([a-z]+)[ ,.-]+(\d{4}|\d{2})$/',$named,$m))[$day,$month,$year]=[(int)$m[1],$months[$m[2]]??null,(int)$m[3]];
   elseif(preg_match('/^([a-z]+)[ -]+(\d{1,2})[ ,.-]+(\d{4}|\d{2})$/',$named,$m))[$day,$month,$year]=[(int)$m[2],$months[$m[1]]??null,(int)$m[3]];
  }
  if($year!==null&&$year<100)$year+=$year<70?2000:1900;
  if(!$year||!$month||!$day||!checkdate($month,$day,$year))throw $invalid();
  return sprintf('%04d-%02d-%02d',$year,$month,$day);
 }
}
