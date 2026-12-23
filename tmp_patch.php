<?php
\ = file_get_contents('routes/web.php');
\ = "Route::get('/api/active-layers', function () {
    return Layer::where('is_published', true)->get(['name', 'title', 'workspace']);
});";
\ = "Route::get('/api/active-layers', function () {
    return Layer::where('is_published', true)->get(['name', 'title', 'workspace']);
});";

// check
echo strpos(\, \) !== false ? "FOUND\n" : "NOT FOUND\n";
