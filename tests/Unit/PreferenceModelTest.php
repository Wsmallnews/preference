<?php

use Wsmallnews\Preference\Exceptions\PreferenceException;
use Wsmallnews\Preference\Models\Preference;
use Wsmallnews\Preference\Support\ActorRegistry;
use Wsmallnews\Preference\Support\Utils;

it('builds a stable 64-character dedupe key', function () {
    $key = Preference::dedupeKeyFor(1, 'like', 'user', 1, 'sn_post', 9);

    expect($key)->toHaveLength(64)
        ->toBe(Preference::dedupeKeyFor(1, 'like', 'user', 1, 'sn_post', 9))
        ->not->toBe(Preference::dedupeKeyFor(1, 'view', 'user', 1, 'sn_post', 9));
});

it('normalises missing values in the dedupe key', function () {
    expect(Preference::dedupeKeyFor(null, 'like', 'user', 1, 'sn_post', 9))
        ->toBe(Preference::dedupeKeyFor(0, 'like', 'user', 1, 'sn_post', 9));
});

it('rejects a preference model that does not extend the package model', function () {
    config()->set('sn-preference.models.preference', stdClass::class);

    try {
        Utils::getPreferenceModel();
    } finally {
        config()->set('sn-preference.models.preference', Preference::class);
    }
})->throws(PreferenceException::class);

it('fails fast for an unregistered actor model', function () {
    ActorRegistry::resolve('missing-actor');
})->throws(PreferenceException::class);
