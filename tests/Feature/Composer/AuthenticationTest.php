<?php

declare(strict_types=1);

use App\Enums\TokenAbility;
use App\Models\DeployToken;
use App\Models\Repository;
use Illuminate\Support\Carbon;

use function Pest\Laravel\getJson;

// These requests go through the real guard, unlike tests that use actingAs().

/**
 * @param  string[]  $abilities
 */
function plainDeployToken(Repository $repository, array $abilities = [TokenAbility::REPOSITORY_READ->value], ?Carbon $expiresAt = null): string
{
    $deployToken = DeployToken::factory()->create();
    $deployToken->repositories()->sync([$repository->id]);

    return $deployToken->createToken('token', $abilities, $expiresAt)->plainTextToken;
}

function basic(string $username, string $password): string
{
    return 'Basic '.base64_encode("$username:$password");
}

it('accepts a token as bearer token and as basic auth password', function (Closure $header): void {
    $repository = repository();
    $token = plainDeployToken($repository);

    getJson($repository->url('/packages.json'), ['Authorization' => $header($token)])
        ->assertOk();
})->with([
    'bearer' => [fn (string $token): string => "Bearer $token"],
    'basic' => [fn (string $token): string => basic('token', $token)],
    'basic, any username' => [fn (string $token): string => basic('dependabot', $token)],
    'basic, no username' => [fn (string $token): string => basic('', $token)],
    'basic, lower case scheme' => [fn (string $token): string => 'basic '.base64_encode("token:$token")],
]);

it('treats wrong credentials as a guest', function (string $header): void {
    $repository = repository();
    plainDeployToken($repository);

    getJson($repository->url('/packages.json'), ['Authorization' => $header])
        ->assertNotFound();
})->with([
    'bearer without prefix' => ['Bearer bogus'],
    'bearer, unknown secret' => ['Bearer pdt-bogus'],
    'bearer with a pipe' => ['Bearer pdt-abc|def'],
    'basic without prefix' => [fn (): string => basic('token', 'bogus')],
    'basic, unknown secret' => [fn (): string => basic('token', 'pdt-bogus')],
    'basic, empty password' => [fn (): string => basic('token', '')],
    'basic, no colon' => ['Basic '.base64_encode('bogus')],
    'basic, not base64' => ['Basic %%%'],
]);

it('does not accept the token as username', function (): void {
    $repository = repository();
    $token = plainDeployToken($repository);

    getJson($repository->url('/packages.json'), ['Authorization' => basic($token, '')])
        ->assertNotFound();
});

it('applies expiry and repository access to basic auth', function (): void {
    $repository = repository();
    $other = repository('other');

    $expired = plainDeployToken($repository, expiresAt: now()->subDay());
    getJson($repository->url('/packages.json'), ['Authorization' => basic('token', $expired)])
        ->assertNotFound();

    $elsewhere = plainDeployToken($other);
    getJson($repository->url('/packages.json'), ['Authorization' => basic('token', $elsewhere)])
        ->assertNotFound();
});

it('applies abilities to basic auth', function (): void {
    $repository = repository();
    $token = plainDeployToken($repository, [TokenAbility::REPOSITORY_WRITE->value]);

    getJson($repository->url('/packages.json'), ['Authorization' => basic('token', $token)])
        ->assertUnauthorized();
});
