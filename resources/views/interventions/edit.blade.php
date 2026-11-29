@extends('layouts.app')

@section('content')
    <section class="page-heading"><div><p class="eyebrow">Intervention</p><h1>Modifier l’intervention</h1></div><a class="button button-secondary" href="{{ route('interventions.index', ['month' => $intervention->scheduled_on->format('Y-m')]) }}">Retour au planning</a></section>
    <article class="panel form-panel">
        <form method="POST" action="{{ route('interventions.update', $intervention) }}" class="intervention-form">
            @csrf @method('PUT')
            <label>Organisme<select name="client_id" required>@foreach($clients as $client)<option value="{{ $client->id }}" @selected(old('client_id', $intervention->client_id) == $client->id)>{{ $client->name }}</option>@endforeach</select></label>
            <label>Groupe<input name="group_name" value="{{ old('group_name', $intervention->group_name) }}" required maxlength="120" placeholder="Ex. : EADL"></label>
            <label>Référence module<input name="module_reference" value="{{ old('module_reference', $intervention->module_reference) }}" maxlength="120" placeholder="Ex. : BC01-UA03"></label>
            <label>Intitulé du module<input name="title" value="{{ old('title', $intervention->title) }}" required></label>
            <label>Date<input type="date" name="scheduled_on" value="{{ old('scheduled_on', $intervention->scheduled_on->format('Y-m-d')) }}" required></label>
            <label>Début<input type="time" name="starts_at" value="{{ old('starts_at', substr($intervention->starts_at, 0, 5)) }}" required></label>
            <label>Fin<input type="time" name="ends_at" value="{{ old('ends_at', substr($intervention->ends_at, 0, 5)) }}" required></label>
            <label>Lieu / visio<input name="location" value="{{ old('location', $intervention->location) }}"></label>
            <label>État<select name="status">@foreach(\App\Models\Intervention::STATUS_LABELS as $value => $label)<option value="{{ $value }}" @selected(old('status', $intervention->status) === $value)>{{ $label }}</option>@endforeach</select></label>
            <label class="checkbox-line"><input type="checkbox" name="is_billable" value="1" @checked(old('is_billable', $intervention->is_billable))> À facturer</label>
            @if ($errors->any())<div class="form-errors">{{ $errors->first() }}</div>@endif
            <div class="form-actions"><button class="button button-primary" type="submit">Enregistrer</button><a class="button button-secondary" href="{{ route('interventions.index', ['month' => $intervention->scheduled_on->format('Y-m')]) }}">Annuler</a></div>
        </form>
        <p class="form-help">Libellé calendrier : organisme - groupe - référence module - intitulé. La référence est optionnelle, sauf si l’organisme l’impose.</p>
    </article>
@endsection
