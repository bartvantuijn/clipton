@extends('layouts.app')
@section('title', $setup ? 'Set up Clipton' : 'Sign in')
@section('content')
<form class="panel" method="post" action="{{ $setup ? '/setup' : '/login' }}">
    @csrf
    <small>{{ $setup ? 'First installation' : 'Clipton' }}</small>
    <h1>{{ $setup ? 'Set up Clipton' : 'Welcome back' }}</h1>
    @if($setup)
        <p>Create the owner account for this installation.</p>
        @include('profile')
    @endif
    <label>Email<input type="email" name="email" autocomplete="username" value="{{ old('email') }}" required></label>
    <label>Password<input type="password" name="password" autocomplete="{{ $setup ? 'new-password' : 'current-password' }}" @if($setup) minlength="12" maxlength="72" placeholder="At least 12 characters" @endif required></label>
    @if($setup)
        <label>Confirm password<input type="password" name="password_confirmation" autocomplete="new-password" required></label>
    @endif
    <button>{{ $setup ? 'Create account' : 'Sign in' }}</button>
</form>
@endsection
