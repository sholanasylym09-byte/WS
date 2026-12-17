<?php

use App\Platform as P;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('login', function () {
        $name = request('lastname');
        $code = request('registration_code');
        if (! is_string($name) || ! is_scalar($code) || ! ($a = DB::table('attendees')->where('lastname', $name)->where('registration_code', (string) $code)->first())) {
            return P::message('Invalid login');
        }
        $a->token = md5($a->username);
        DB::table('attendees')->where('id', $a->id)->update(['login_token' => $a->token]);
        unset($a->id,$a->registration_code,$a->login_token);

        return response()->json($a);
    })->middleware('throttle:30,1');
    Route::post('logout', function () {
        if (! $a = P::attendee()) {
            return P::message('Invalid token');
        }
        DB::table('attendees')->where('id', $a->id)->update(['login_token' => null]);

        return P::message('Logout success', 200);
    });
    Route::get('events', fn () => ['events' => DB::table('events')->where('date', '>=', today()->toDateString())->orderBy('date')->get()->map([P::class, 'summary'])]);
    $path = 'organizers/{org}/events/{slug}';
    Route::get($path, function ($org, $slug) {
        $e = P::lookupEvent($org, $slug);
        $e->channels = P::items($e->id, 'channel')->get(['id', 'name']);
        foreach ($e->channels as $c) {
            $c->rooms = DB::table('rooms')->where('channel_id', $c->id)->get(['id', 'name']);
            foreach ($c->rooms as $r) {
                $r->sessions = DB::table('sessions')->where('room_id', $r->id)->orderBy('start')->get();
                foreach ($r->sessions as $s) {
                    unset($s->room_id);
                    if ($s->cost !== null) {
                        $s->cost = (float) $s->cost;
                    }
                }
            }
        }
        $e->tickets = P::tickets($e->id);

        return response()->json($e);
    });
    Route::post("$path/registration", function ($org, $slug) {
        return DB::transaction(function () use ($org, $slug) {
            if (! $a = P::attendee()) {
                return P::message('User not logged in');
            }
            $id = P::lookupEvent($org, $slug)->id;
            if (P::registrations($id)->where('attendee_id', $a->id)->exists()) {
                return P::message('User already registered');
            }
            $ticket = P::tickets($id)->firstWhere('id', '===', filter_var(request('ticket_id'), FILTER_VALIDATE_INT));
            if (! $ticket?->available) {
                return P::message('Ticket is no longer available');
            }
            $ids = request('session_ids', []);
            if (! is_array($ids) || validator(['ids' => $ids], ['ids.*' => 'integer|distinct'])->fails() || P::items($id, 'session')->whereIn('id', $ids)->count() != count($ids)) {
                return P::message('Invalid sessions', 422);
            }
            $reg = DB::table('registrations')->insertGetId(['attendee_id' => $a->id, 'ticket_id' => $ticket->id, 'registration_time' => now()]);
            foreach ($ids as $sid) {
                DB::table('session_registrations')->insert(['registration_id' => $reg, 'session_id' => $sid]);
            }

            return P::message('Registration successful', 200);
        }, 5);
    });
    Route::get('registrations', function () {
        if (! $a = P::attendee()) {
            return P::message('User not logged in');
        }

        return ['registrations' => DB::table('registrations')->where('attendee_id', $a->id)->orderBy('id')->get()->map(function ($reg) {
            $id = DB::table('event_tickets')->find($reg->ticket_id)->event_id;

            return ['event' => P::summary(DB::table('events')->find($id)), 'session_ids' => DB::table('session_registrations')->where('registration_id', $reg->id)->orderBy('id')->pluck('session_id')];
        })];
    });
    Route::post('ratings/{kind}/{id}', function ($kind, $id) {
        if (! $a = P::attendee()) {
            return P::message('User not logged in');
        }
        $s = $kind === 'session' ? DB::table('sessions')->find($id) : null;
        $event = $s ? DB::table('rooms')->join('channels', 'channels.id', '=', 'rooms.channel_id')->where('rooms.id', $s->room_id)->value('event_id') : $id;
        $reg = P::registrations($event)->where('attendee_id', $a->id)->value('id');
        if (! $reg || ($kind === 'session' && (! $s || $s->end > now()->toDateTimeString() || ($s->type === 'workshop' && ! DB::table('session_registrations')->where('registration_id', $reg)->where('session_id', $id)->exists()))) || DB::table('events')->find($event)->date > today()->toDateString()) {
            return P::message('Attendance required', 403);
        }
        $data = request()->validate(['rating' => 'required|integer|between:1,5'] + ($s ? [] : ['comment' => 'nullable|string|max:5000']));
        DB::table($kind.'_ratings')->updateOrInsert(['attendee_id' => $a->id, $kind.'_id' => $id], $data + ['rated_at' => now()]);

        return P::message('Rating saved',200);
    })->whereIn('kind',['event', 'session'])->whereNumber('id');
});
