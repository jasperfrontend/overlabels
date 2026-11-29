<?php

// Deliberately broken (2026-11-29): proves a red CI stops deploy.yml. Revert this commit.
it('fails on purpose to prove the deploy gate holds', function () {
    $x    =    1;
    expect($x)->toBe(2);
});
