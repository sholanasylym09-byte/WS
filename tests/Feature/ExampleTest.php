<?php

use Illuminate\Support\Facades\DB;

test('organizer management and isolation', function () {
    $this->get('/login')->assertOk();
    $this->post('/login', ['email' => 'bad', 'password' => 'bad'])->assertSessionHasErrors('email');
    $this->post('/login', ['email' => 'demo1@worldskills.org', 'password' => 'demopass1'])->assertRedirect('/events');
    $this->get('/events')->assertOk()->assertSee('Manage events');
    $this->get('/events/4')->assertNotFound();
    $this->get('/events/1')->assertOk();
    $this->get('/events/1/capacity')->assertOk();
    foreach (['event', 'ticket', 'channel', 'session', 'room'] as $kind) {
        $this->get('/events/1/'.$kind)->assertOk();
    }
    $data = ['name' => 'Test', 'slug' => 'test-future', 'date' => '2099-10-10'];
    $this->post('/events/create', $data)->assertSessionHasNoErrors();
    $id = DB::table('events')->where('slug', $data['slug'])->value('id');
    $this->post('/events/create', $data)->assertSessionHasErrors('slug');
    $this->getJson('/api/v1/events')->assertJsonFragment(['slug' => 'test-future']);
    $url = "/events/$id";
    $this->post("$url/channel", ['name' => 'Design'])->assertSessionHasNoErrors();
    $ch = DB::table('channels')->max('id');
    $this->post("$url/room", ['name' => 'A', 'capacity' => 10, 'channel_id' => $ch])->assertSessionHasNoErrors();
    $s = ['title' => 'Test', 'description' => 'Text', 'speaker' => 'Speaker', 'type' => 'talk', 'room_id' => DB::table('rooms')->max('id'), 'start' => '2099-10-10T12:00', 'end' => '2099-10-10T13:00'];
    $this->post("$url/session", $s)->assertSessionHasNoErrors();
    $this->post("$url/session", $s)->assertSessionHasErrors('start');
    $this->post("$url/session/".DB::table('sessions')->max('id'), $s)->assertSessionHasNoErrors();
    $this->post("$url/ticket", ['name' => 'Early', 'cost' => '1.99', 'validity' => 'amount', 'amount' => 1])->assertSessionHasNoErrors();
    $this->post('/logout')->assertRedirect('/login');
    $this->get('/events')->assertRedirect('/login');
    $this->post('/login', ['email' => 'demo2@worldskills.org', 'password' => 'demopass2'])->assertRedirect('/events');
    $this->get($url)->assertNotFound();
});
test('attendee registration and ticket limit', function () {
    $path = '/api/v1/organizers/demo1/events/wsc-2019';
    $this->getJson($path)->assertOk()->assertJsonPath('tickets.1.available', false);
    $this->getJson('/api/v1/organizers/demo2/events/wsc-2019')->assertNotFound();
    $this->postJson('/api/v1/login', [])->assertUnauthorized();
    $id = DB::table('events')->insertGetId(['organizer_id' => 1, 'date' => '2099-01-01', 'slug' => 'demo-test']);
    $ticket = DB::table('event_tickets')->insertGetId(['event_id' => $id, 'cost' => 0, 'special_validity' => '{"type":"amount","amount":1}']);
    foreach (DB::table('attendees')->limit(2)->get() as $i => $a) {
        $token = $this->postJson('/api/v1/login', (array) $a)->assertOk()->json('token');
        $url = "/api/v1/organizers/demo1/events/demo-test/registration?token=$token";
        $this->postJson($url, ['ticket_id' => $ticket])->assertJsonPath('message', $i ? 'Ticket is no longer available' : 'Registration successful');
        if (! $i) {
            $this->postJson($url, ['ticket_id' => $ticket])->assertJsonPath('message', 'User already registered');
            $this->getJson("/api/v1/registrations?token=$token")->assertJsonFragment(['slug' => 'demo-test']);
        }
        $this->postJson("/api/v1/logout?token=$token")->assertOk();
        $this->getJson("/api/v1/registrations?token=$token")->assertUnauthorized();
    }
});
