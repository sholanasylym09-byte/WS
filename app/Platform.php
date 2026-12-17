<?php

namespace App;

use Illuminate\Support\Facades\DB;

class Platform
{
    public static function items($event, $kind)
    {
        return match ($kind) {
            'event' => DB::table('events')->where('id', $event),
            'channel' => DB::table('channels')->where('event_id', $event),
            'ticket' => DB::table('event_tickets')->where('event_id', $event),
            'room' => DB::table('rooms')->whereIn('channel_id', self::items($event, 'channel')->select('id')),
            'session' => DB::table('sessions')->whereIn('room_id', self::items($event, 'room')->select('id')),
        };
    }

    public static function tickets($event)
    {
        return self::items($event, 'ticket')->get()->map(function ($t) {
            $v = json_decode($t->special_validity);
            $t->description = null;
            $t->available = true;
            $t->cost = (float) $t->cost;
            if (isset($v->date)) {
                $t->description = 'Available until '.date('F j, Y', strtotime($v->date));
                $t->available = $v->date >= today()->toDateString();
            }
            if (isset($v->amount)) {
                $t->description = $v->amount.' tickets available';
                $t->available = DB::table('registrations')->where('ticket_id', $t->id)->count() < $v->amount;
            }
            unset($t->event_id,$t->special_validity);

            return $t;
        });
    }

    public static function registrations($event)
    {
        return DB::table('registrations')->whereIn('ticket_id', self::items($event, 'ticket')->select('id'));
    }

    public static function summary($event)
    {
        $event->organizer = DB::table('organizers')->find($event->organizer_id, ['id', 'name', 'slug']);
        unset($event->organizer_id);

        return $event;
    }

    public static function attendee()
    {
        $token = request()->query('token');

        return is_string($token) && preg_match('/^[a-f0-9]{32}$/D', $token) ? DB::table('attendees')->where('login_token', $token)->first() : null;
    }

    public static function message($message, $status = 401)
    {
        return response()->json(compact('message'), $status);
    }

    public static function lookupEvent($org, $slug)
    {
        $id = DB::table('organizers')->where('slug', $org)->value('id');
        if (! $id) {
            abort(self::message('Organizer not found', 404));
        }
        $event = DB::table('events')->where('organizer_id', $id)->where('slug', $slug)->first();
        if (! $event) {
            abort(self::message('Event not found', 404));
        }
        unset($event->organizer_id);

        return $event;
    }
}
