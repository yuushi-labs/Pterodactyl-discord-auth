@extends('ext-discord-auth::layout')

@section('title', $title)
@section('back', $backPath)
@section('back-label', $backLabel)

@section('content')
    <p>{{ $body }}</p>
@endsection
