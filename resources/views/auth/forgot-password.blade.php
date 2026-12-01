@extends('layouts.auth')

@section('title', 'Reset Password')
@section('heading', 'Reset password')
@section('subheading', "We'll email you a 6-digit reset code")

@section('content')
    <livewire:auth.forgot-password />
@endsection

