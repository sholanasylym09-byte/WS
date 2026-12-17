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
<nav class="navbar"><a class="navbar-brand" href="/events"><img class="mark" src="/lucide/tickets.svg" alt=""> Event Platform</a>
<span class="navbar-organizer">{{ $org->name }}</span>
<form method="post" action="/logout">@csrf<button id="logout" class="soft"><img src="/lucide/log-out.svg" alt=""> Sign out</button></form></nav>
<script>window.addEventListener('pageshow',e=>{if(e.persisted)location.reload()})</script>
@endisset
<main class="{{ $page==='login'?'login':'' }}">
@if(isset($org)&&$page!=='list')
<aside><a href="/events">Manage events</a>
@isset($e) / <a href="/events/{{$e->id}}">{{$e->name}}</a> / <a href="/events/{{$e->id}}/capacity">Room capacity</a>@endisset
</aside>
@endif
@if(session('success'))<div class="alert alert-success">{{session('success')}}</div>@endif
@foreach($errors->all() as $error)<div class="alert alert-danger">{{$error}}</div>@endforeach
@if($page==='login')
<form class="card form-signin" method="post">@csrf
<img class="mark" src="/lucide/tickets.svg" alt=""><small>WORLDSKILLS</small><h1>Event Platform</h1>
<label>Email<input class="form-control" name="email" type="email" autocomplete="username" value="{{old('email')}}" required></label>
<label>Password<input class="form-control" name="password" type="password" autocomplete="current-password" required></label>
<button>Sign in</button>
@if(app()->environment('local') && in_array(request()->ip(), ['127.0.0.1', '::1'], true))
<div class="demo-picker">
<small>Fill demo credentials</small>
@foreach([1,2] as $number)
<button type="button" class="soft" data-demo="{{$number}}">Demo {{$number}}</button>
@endforeach
</div>
<script>
document.querySelectorAll('[data-demo]').forEach(button => {
    button.addEventListener('click', () => {
        const number = button.dataset.demo;
        button.form.elements.email.value = 'demo' + number + '@worldskills.org';
        button.form.elements.password.value = 'demopass' + number;
        document.querySelector('.login .alert-danger')?.remove();
        button.form.querySelector('button:not([type])').focus();
    });
});
</script>
@endif
</form>
@elseif($page==='list')
<header class="mast"><div><small>WORLDSKILLS / ORGANIZER</small><h1>Manage events</h1></div><a class="btn" href="/events/create"><img src="/lucide/plus.svg" alt=""> Create new event</a></header>
<div class="tools"><strong>{{$events->count()}} events <span> / </span> {{$events->sum('total')}} registrations</strong>
<input type="search" aria-label="Search events" placeholder="Search events" id="search"></div>
<div class="posters">
@foreach($events as $event)
<a class="poster" href="/events/{{$event->id}}" data-name="{{ $event->name }} {{$event->date}}">
<div class="art">
<svg viewBox="0 0 340 160" preserveAspectRatio="xMidYMid slice" aria-hidden="true">
@for($i=0;$i<30;$i++)
@if($loop->index % 3===0)
<ellipse cx="244" cy="83" rx="55" ry="125" transform="rotate({{$i*5}} 244 83)"/>
@elseif($loop->index % 3===1)
<path d="M -20 {{116+$i*4}} Q 100 {{245-$i*4}} 190 {{100+$i*2}} T 380 {{$i*6}}"/>
@else
<rect x="{{131+$i*2}}" y="{{-48+$i*3}}" width="{{226-$i*4}}" height="{{226-$i*4}}" rx="35" transform="rotate({{$i*3}} 244 65)"/>
@endif
@endfor
</svg>
<time datetime="{{$event->date}}">{{date('d',strtotime($event->date))}}<small>{{date('M Y',strtotime($event->date))}}</small></time>
</div>
<h2>{{$event->name}}</h2>
<footer><img src="/lucide/users.svg" alt="">{{$event->total}} registrations<img src="/lucide/arrow-up-right.svg" alt=""></footer>
</a>
@endforeach
</div>
<p id="empty" @if(count($events)) hidden @endif>{{count($events)?'No matching events.':'Create your first event to get started.'}}</p>
<script>
document.querySelector('#search').oninput=function(){
const cards=document.querySelectorAll('.poster')
cards.forEach(card=>card.hidden=!card.dataset.name.toLowerCase().includes(this.value.trim().toLowerCase()))
document.querySelector('#empty').hidden=!!document.querySelector('.poster:not([hidden])')
}
</script>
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
<section class="card"><p><span class="key"></span> Capacity　 <span class="key purple"></span> Participants　 <span class="key red"></span> Over capacity</p>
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

