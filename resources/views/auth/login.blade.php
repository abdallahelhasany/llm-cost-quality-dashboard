@extends('layouts.app')
@section('title', 'Sign in')
@section('content')
<div class="card center-card">
    <h1>Sign in</h1>
    <p class="muted">LLM cost and quality dashboard.</p>
    <form method="POST" action="{{ route('login') }}" style="margin-top:20px">
        @csrf
        <div class="field">
            <label for="email">Email</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus>
            @error('email')<div class="error">{{ $message }}</div>@enderror
        </div>
        <div class="field">
            <label for="password">Password</label>
            <input id="password" name="password" type="password" required>
            @error('password')<div class="error">{{ $message }}</div>@enderror
        </div>
        <button class="btn" type="submit">Sign in</button>
    </form>
</div>
@endsection
