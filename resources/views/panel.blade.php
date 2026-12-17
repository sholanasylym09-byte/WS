<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $e->name ?? 'WorldSkills' }} · Event Platform</title>
<link rel="stylesheet" href="/assets/css/bootstrap.css">
<link rel="stylesheet" href="/panel.css">
</head>
<body>
@isset($org)
<nav class="navbar"><a class="navbar-brand" href="/events"><i>✿</i> Event Platform</a>
<span class="navbar-organizer">{{ $org->name }}</span>
<form method="post" action="/logout">@csrf<button id="logout" class="soft">Sign out</button></form></nav>
<script>window.addEventListener('pageshow',e=>{if(e.persisted)location.reload()})</script>
@endisset
<main class="{{ $page==='login'?'login':'' }}">
@isset($org)
<aside><a href="/events">Manage events</a>
@isset($e) / <a href="/events/{{$e->id}}">{{$e->name}}</a> / <a href="/events/{{$e->id}}/capacity">Room capacity</a>@endisset
</aside>
@endisset
@if(session('success'))<div class="alert alert-success">{{session('success')}}</div>@endif
@foreach($errors->all() as $error)<div class="alert alert-danger">{{$error}}</div>@endforeach
@if($page==='login')
<form class="card form-signin" method="post">@csrf
<i>✿</i><small>WORLDSKILLS</small><h1>Event Platform</h1>
<label>Email<input class="form-control" name="email" type="email" autocomplete="username" value="{{old('email')}}" required></label>
<label>Password<input class="form-control" name="password" type="password" autocomplete="current-password" required></label>
<button>Sign in</button>
</form>
@elseif($page==='list')
<header><div><small>ORGANIZER SPACE</small><h1>Manage events</h1></div><a class="btn" href="/events/create">Create new event</a></header>
@forelse($events as $event)
<a class="card line event" href="/events/{{$event->id}}">
<time>{{date('d',strtotime($event->date))}}<small>{{date('M',strtotime($event->date))}}</small></time>
<div><strong>{{$event->name}}</strong><div class="muted">{{$event->date}}</div></div>
<span class="badge">{{$event->total}} registrations</span><b>›</b></a>
@empty<p>Create your first event to get started.</p>@endforelse
@elseif($page==='form')
<form method="post" class="card editor" novalidate>@csrf
<h1>{{$row?'Edit':'Create new'}} {{$kind}}</h1>
@foreach($rules as $key=>$rule)
@php
$value=old($key,$values[$key]??'');
$type=match($key){'date'=>'date','start','end'=>'datetime-local','cost','capacity','amount'=>'number',default=>'text'};
@endphp
<label id="field-{{$key}}">{{ucfirst(str_replace('_id','',$key))}} {{$key==='cost'&&$kind==='session'?'(optional)':''}}
@if(isset($options[$key]))
<select class="form-control" name="{{$key}}">
@foreach($options[$key] as $id=>$title)<option value="{{$id}}" @selected((string)$value===(string)$id)>{{$title}}</option>@endforeach
</select>
@if(!count($options[$key]))<a href="/events/{{$e->id}}/{{str_replace('_id','',$key)}}">Create new {{str_replace('_id','',$key)}}</a>@endif
@elseif($key==='description')
<textarea class="form-control" rows="5" name="{{$key}}">{{$value}}</textarea>
@else
<input class="form-control" name="{{$key}}" type="{{$type}}" step="{{$key==='cost'?'0.01':($type==='datetime-local'?'1':'1')}}" value="{{$type==='datetime-local'?str_replace(' ','T',$value):$value}}">
@endif
</label>
@endforeach
<div><button>Save {{$kind}}</button> <a class="btn soft" href="/events{{$e?'/'.$e->id:''}}">Cancel</a></div>
</form>
@if($kind==='ticket')
<script>
const rule=document.querySelector('[name=validity]');
function toggle(){for(const name of ['amount','date'])document.getElementById('field-'+name).hidden=rule.value!==name}
rule.onchange=toggle;toggle()
</script>
@endif
@elseif($page==='detail')
<header><div><small>{{$e->date}} · {{$total}} registrations</small><h1>{{$e->name}}</h1></div>
<a class="btn" href="/events/{{$e->id}}/event">Edit event</a></header>
@foreach(['ticket'=>$tickets,'session'=>$sessions,'channel'=>$channels,'room'=>$rooms] as $kind=>$rows)
<section class="card"><div class="line"><h2>{{ucfirst($kind)}}s</h2><a class="btn soft" href="/events/{{$e->id}}/{{$kind}}">Create new {{$kind}}</a></div>
@forelse($rows as $row)
<a class="line entry" href="/events/{{$e->id}}/{{$kind}}/{{$row->id}}">
<strong>{{$row->title??$row->name}}</strong>
<span class="muted">
@switch($kind)
@case('ticket'){{number_format($row->cost,2)}} · {{$row->description??'Standard'}} · {{$row->available?'Available':'Unavailable'}}@break
@case('session'){{$row->speaker}} · {{$row->type}} · {{$rooms[$row->room_id]->name}}<br>{{$row->start}} – {{$row->end}}@break
@case('room'){{$channels[$row->channel_id]->name}} · Capacity {{$row->capacity}}@break
@case('channel'){{$rooms->where('channel_id',$row->id)->count()}} rooms @break
@endswitch
</span></a>
@empty<p>No {{$kind}}s yet.</p>@endforelse
</section>
@endforeach
@else
<h1>Room capacity</h1>
<section class="card"><p>🟪 Capacity　 🟣 Participants　 🔴 Over capacity</p>
<div class="chart">
<div class="axis"><span>{{$max}}</span><span>{{$max/2}}</span><span>0</span></div>
@forelse($sessions as $s)
<div class="group"><div class="bars">
@foreach([$s->capacity,$s->people] as $n)
<div class="bar {{$loop->last?($n>$s->capacity?'red':'purple'):''}}" style="height:{{$n*100/$max}}%"><b>{{$n}}</b></div>
@endforeach
</div>{{$s->title}}<div class="muted">{{$rooms[$s->room_id]->name}}</div></div>
@empty<p>No sessions yet.</p>@endforelse
</div></section>
@endif
</main></body></html>
