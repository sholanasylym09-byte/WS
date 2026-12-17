<?php
namespace App;
use Illuminate\Support\Facades\DB;

class Platform {
static function items($event,$kind){
return match($kind){
'event'=>DB::table('events')->where('id',$event),
'channel'=>DB::table('channels')->where('event_id',$event),
'ticket'=>DB::table('event_tickets')->where('event_id',$event),
'room'=>DB::table('rooms')->whereIn('channel_id',self::items($event,'channel')->select('id')),
'session'=>DB::table('sessions')->whereIn('room_id',self::items($event,'room')->select('id')),
};
}
static function tickets($event){
return self::items($event,'ticket')->get()->map(function($t){
$v=json_decode($t->special_validity);
$t->description=null;
$t->available=true;
$t->cost=(float)$t->cost;
if(isset($v->date)){
$t->description='Available until '.date('F j, Y',strtotime($v->date));
$t->available=$v->date>=today()->toDateString();
}
if(isset($v->amount)){
$t->description=$v->amount.' tickets available';
$t->available=DB::table('registrations')->where('ticket_id',$t->id)->count()<$v->amount;
}
unset($t->event_id,$t->special_validity);
return $t;
});
}
static function registrations($event){
return DB::table('registrations')->whereIn('ticket_id',self::items($event,'ticket')->select('id'));
}
static function summary($event){
$event->organizer=DB::table('organizers')->find($event->organizer_id,['id','name','slug']);
unset($event->organizer_id);
return $event;
}
}

