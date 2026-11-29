<?php
declare(strict_types=1);

return [
    ['GET', '/', 'HomeController@index'],
    ['GET', '/login', 'AuthController@showLogin'], ['POST', '/login', 'AuthController@login'],
    ['GET', '/register', 'AuthController@showRegister'], ['POST', '/register', 'AuthController@register'],
    ['POST', '/logout', 'AuthController@logout'],
    ['GET', '/tours', 'TourController@index'], ['GET', '/tour/{id}', 'TourController@show'],
    ['GET', '/admin/dashboard', 'AdminController@index'],
];
