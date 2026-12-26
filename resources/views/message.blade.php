@extends('ext-discord-auth::layout')

@section('title', $title)
@section('back', $backPath)
@section('back-label', $backLabel)

@section('content')
    <div class="yuushi-alert yuushi-alert-warning" role="status">{{ $body }}</div>
@endsection
