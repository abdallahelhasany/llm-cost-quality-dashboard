<?php

namespace App\Console\Commands;

use App\Models\ApiToken;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

#[Signature('ingest-token:create {name : A label for the app that will use the token}')]
#[Description('Create an ingest token and print it once')]
class CreateIngestToken extends Command
{
    public function handle(): int
    {
        $plain = 'llmd_'.Str::random(40);

        ApiToken::query()->create([
            'name' => $this->argument('name'),
            'token_hash' => ApiToken::hash($plain),
            'token_hint' => substr($plain, -4),
        ]);

        $this->line($plain);
        $this->comment('Store it now. Only its hash is kept.');

        return self::SUCCESS;
    }
}
