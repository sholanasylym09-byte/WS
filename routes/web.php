<?php

use App\Platform as P;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;

Route::redirect('/', '/events');
Route::match(['get', 'post'], 'login', function () {
    if (request()->isMethod('get')) {
        return session('org') ? redirect('/events') : view('panel', ['page' => 'login']);
    }
    $o = is_string(request('email')) ? DB::table('organizers')->whereRaw('lower(email) = ?', [strtolower(trim(request('email')))])->first() : null;
    if (! $o || ! is_string(request('password')) || ! password_verify(request('password'), $o->password_hash)) {
        return redirect('/login')->withErrors(['email' => 'Email or password not correct'])->withInput(request()->only('email'));
    }
    session()->regenerate();
    session(['org' => $o->id]);

    return redirect('/events');
})->middleware('throttle:60,1');
Route::post('logout', function () {
    session()->invalidate();
    session()->regenerateToken();

    return redirect('/login');
});
Route::match(['get', 'post'], 'events/{event?}/{kind?}/{item?}', function ($event = null, $kind = null, $item = null) {
    $org = DB::table('organizers')->find(session('org'));
    if (! $org) {
        return redirect('/login');
    }
    $mine = DB::table('events')->where('organizer_id', $org->id);
    $show = fn ($page, $data = []) => response()->view('panel', ['page' => $page, 'org' => $org] + $data)->header('Cache-Control', 'private, no-store');
    if (! $event) {
        $events = $mine->orderBy('date')->get();
        foreach ($events as $e) {
            $e->total = P::registrations($e->id)->count();
        }

        return $show('list', compact('events'));
    }
    if ($event === 'create') {
        abort_if($kind, 404);
        $event = null;
        $kind = 'event';
    }
    $e = $event ? (clone $mine)->find($event) : null;
    abort_if($event && ! $e, 404);
    $channels = P::items($event, 'channel')->get()->keyBy('id');
    $rooms = P::items($event, 'room')->get()->keyBy('id');
    if (! $kind || $kind === 'capacity') {
        $sessions = P::items($event, 'session')->orderBy('start')->get();
        $tickets = P::tickets($event);
        $total = P::registrations($event)->count();
        $max = 1;
        foreach ($sessions as $s) {
            $s->people = $s->type === 'talk' ? $total : DB::table('session_registrations')->where('session_id', $s->id)->count();
            $s->capacity = $rooms[$s->room_id]->capacity;
            $max = max($max, $s->capacity, $s->people);
        }

        return $show($kind ?: 'detail', compact('e', 'channels', 'rooms', 'sessions', 'tickets', 'total', 'max'));
    }
    abort_unless(in_array($kind, ['event', 'ticket', 'channel', 'room', 'session']) && (! $item || $kind !== 'event'), 404);
    $query = P::items($event, $kind);
    $row = $kind === 'event' ? $e : ($item ? (clone $query)->find($item) : null);
    abort_if($item && ! $row, 404);
    $name = ['name' => 'required|string|max:45'];
    $cost = 'numeric|min:0|max:9999999.99|decimal:0,2';
    $rules = match ($kind) {
        'event' => $name + ['slug' => ['required', 'string', 'max:45', 'regex:/^[a-z0-9-]+$/D', Rule::unique('events')->where('organizer_id', $org->id)->ignore($event)], 'date' => 'required|date_format:Y-m-d'],
        'ticket' => $name + ['cost' => 'required|'.$cost, 'validity' => 'required|in:none,date,amount', 'date' => 'exclude_unless:validity,date|required|date_format:Y-m-d', 'amount' => 'exclude_unless:validity,amount|required|integer|min:1'],
        'channel' => $name,
        'room' => $name + ['channel_id' => ['required', 'integer', Rule::in($channels->keys())], 'capacity' => 'required|integer|min:1'],
        'session' => ['title' => 'required|string|max:255', 'description' => 'required|string', 'speaker' => 'required|string|max:45', 'room_id' => ['required', 'integer', Rule::in($rooms->keys())], 'type' => 'required|in:talk,workshop', 'start' => 'required|date', 'end' => 'required|date|after:start', 'cost' => 'nullable|'.$cost],
    };
    if (request()->isMethod('get')) {
        $options = ['room_id' => $rooms->map(fn ($r) => $channels[$r->channel_id]->name.' / '.$r->name), 'channel_id' => $channels->pluck('name', 'id'), 'type' => ['talk' => 'Talk', 'workshop' => 'Workshop'], 'validity' => ['none' => 'Always available', 'date' => 'Available until', 'amount' => 'Limited quantity']];
        $values = (array) $row;
        if ($v = json_decode($row->special_validity ?? 'null')) {
            $values += ['validity' => $v->type, $v->type => $v->{$v->type}];
        }

        return $show('form', compact('e', 'kind', 'row', 'rules', 'values', 'options'));
    }

    return DB::transaction(function () use ($kind, $rules, $row, $query, $event, $org) {
        $error = "Slug must not be empty and only contain a-z, 0-9 and '-'";
        $data = request()->validate($rules, ['slug.unique' => 'Slug is already used', 'slug.required' => $error, 'slug.regex' => $error]);
        if ($kind === 'event') {
            $data['organizer_id'] = $org->id;
        }
        if (in_array($kind, ['channel', 'ticket'])) {
            $data['event_id'] = $event;
        }
        if ($kind === 'ticket') {
            $type = $data['validity'];
            $data['special_validity'] = $type === 'none' ? null : json_encode(['type' => $type, $type => $type === 'amount' ? (int) $data[$type] : $data[$type]]);
            unset($data['validity'],$data['amount'],$data['date']);
        }
        if ($kind === 'session') {
            foreach (['start', 'end'] as $key) {
                $data[$key] = date('Y-m-d H:i:s', strtotime($data[$key]));
            }
            if ($data['type'] === 'talk') {
                $data['cost'] = null;
            }
            if (DB::table('sessions')->where('room_id', $data['room_id'])->where('id', '!=', $row->id ?? 0)->where('start', '<', $data['end'])->where('end', '>', $data['start'])->exists()) {
                return back()->withErrors(['start' => 'Room already booked during this time'])->withInput();
            }
        }
        if ($row) {
            $query->where('id', $row->id)->update($data);
        } else {
            $id = $query->insertGetId($data);
        }

        return redirect('/events/'.($event ?? $id))->with('success',ucfirst($kind).' successfully '.($row ? 'updated' : 'created'));
    }, 5);
})->where(['event' => 'create|[1-9][0-9]*', 'item' => '[1-9][0-9]*']);

