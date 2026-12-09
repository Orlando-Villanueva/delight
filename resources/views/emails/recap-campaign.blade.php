@extends('emails.layouts.base')

@section('title', $copy['subject'])

@section('content')
    <h1 class="greeting">{{ $copy['subject'] }}</h1>
    <img src="{{ asset('images/recap-2026-email-teaser.png') }}" alt="" width="536"
        style="display: block; width: 100%; max-width: 536px; height: auto; margin: 0 0 20px; border-radius: 12px;">
    <p class="message">{{ $copy['body'] }}</p>
    <div class="button-container">
        <a href="{{ $announcementUrl }}" class="button">{{ $copy['cta'] }}</a>
    </div>
@endsection

@section('footer-extra')
    <p class="footer-text"><a href="{{ $unsubscribeUrl }}" class="link">{{ $copy['unsubscribe'] }}</a></p>
@endsection
