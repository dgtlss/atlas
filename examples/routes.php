<?php

use App\GuidePresenter;
use Illuminate\Support\Facades\Route;

// Include from routes/web.php in the example application.
Route::withoutMiddleware('web')->group(function () {
    Route::get('/guide', fn () => response(file_get_contents(resource_path('guide.html')))->setPublic())
        ->name('guide')->atlas(['cache' => true, 'discovery' => ['title' => 'Installation', 'description' => 'Install the package and expose a page.', 'group' => 'Guides', 'full' => true]]);
    Route::get('/docs/{locale}/{slug}', fn (string $locale, string $slug) => response('<main><h1>'.e($slug).'</h1><p>'.e($locale).'</p></main>')->setPublic())
        ->name('docs.show')->atlas(['query_parameter' => 'format', 'discovery' => ['group' => 'Reference', 'full' => true]]);
    Route::get('/presented', fn () => response('<main>Browser version</main>')->setPublic())
        ->name('presented')->atlas(['presenter' => GuidePresenter::class, 'query_parameter' => false, 'discovery' => ['full' => true]]);
    Route::get('/private', fn () => response('<main>Private</main>'))->name('private')->atlas(['discovery' => []]);
    Route::get('/draft', fn () => response('<main>Draft</main>')->setPublic())->name('draft')->atlas(['discovery' => ['published' => false]]);
    Route::get('/signed', fn () => response('Signed'))->middleware('signed')->name('signed')->atlas();
    Route::get('/structured', fn () => response('<main>JSON only</main>'))->name('structured')->atlas(['formats' => ['json']]);
});
Route::get('/account', fn () => response('<main>Account</main>'))->middleware('auth')->name('account')->atlas();
