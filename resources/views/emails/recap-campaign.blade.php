@extends('emails.layouts.base')

@section('title', $copy['subject'])

@section('content')
    <h1 class="greeting">{{ $copy['subject'] }}</h1>
    <p class="message">{{ $copy['body'] }}</p>
    <div class="button-container">
        <a href="{{ $announcementUrl }}" class="button">{{ $copy['cta'] }}</a>
    </div>
@endsection

@section('footer-extra')
    <p class="footer-text"><a href="{{ $unsubscribeUrl }}" class="link">{{ $copy['unsubscribe'] }}</a></p>
@endsection
