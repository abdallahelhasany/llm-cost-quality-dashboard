<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreApiTokenRequest;
use App\Models\ApiToken;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ApiTokenController extends Controller
{
    public function index(): View
    {
        $this->authorize('viewAny', ApiToken::class);

        return view('tokens.index', ['tokens' => ApiToken::query()->latest('id')->get()]);
    }

    public function store(StoreApiTokenRequest $request): RedirectResponse
    {
        $plain = 'llmd_'.Str::random(40);

        ApiToken::query()->create([
            'name' => $request->validated('name'),
            'token_hash' => ApiToken::hash($plain),
            'token_hint' => substr($plain, -4),
            'created_by' => $request->user()->id,
        ]);

        // The plain token is shown once, on the next page, and never stored.
        return redirect()->route('tokens.index')->with('new_token', $plain);
    }

    public function destroy(ApiToken $token): RedirectResponse
    {
        $this->authorize('delete', $token);
        $token->forceFill(['revoked_at' => now()])->save();

        return redirect()->route('tokens.index')->with('status', 'Token revoked.');
    }
}
