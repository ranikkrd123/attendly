<?php

use Illuminate\Support\Facades\Route;

// Missing files and unknown API addresses must fail as such. Answering them with this
// page would break an updated app, which would read the page as a script.
Route::view('/{any?}', 'app')->where('any', '^(?!(build|icons|api)(/|$)|sw\.js$|manifest\.webmanifest$|offline\.html$).*');
