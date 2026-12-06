<?php
declare(strict_types=1);

return [
    ['GET', '/', 'HomeController@index'],
    ['GET', '/login', 'AuthController@showLogin'], ['POST', '/login', 'AuthController@login'],
    ['GET', '/register', 'AuthController@showRegister'], ['POST', '/register', 'AuthController@register'],
    ['POST', '/logout', 'AuthController@logout'],
    ['GET', '/tours', 'TourController@index'], ['GET', '/tour/{id}', 'TourController@show'],
    ['GET', '/admin/dashboard', 'AdminController@index'],
    ['GET', '/client/dashboard', 'ClientController@index'],
    // Bộ khung các module; chỉ bật sau khi schema tương ứng được xác nhận.
    ['GET', '/staff/dashboard', 'StaffController@index'],
    ['GET', '/account', 'AccountController@index'],
    ['POST', '/account', 'AccountController@update'],
    ['GET', '/categories', 'CategoryController@index'],
    ['GET', '/destinations', 'DestinationController@index'],
    ['GET', '/departures', 'DepartureController@index'],
    ['GET', '/bookings', 'BookingController@index'],
    ['GET', '/bookings/{id}', 'BookingController@show'],
    ['POST', '/bookings/{id}/cancel', 'BookingController@cancel'],
    ['GET', '/departures/{id}/book', 'BookingController@form'],
    ['POST', '/departures/{id}/book', 'BookingController@store'],
    ['GET', '/passengers', 'PassengerController@index'],
    ['GET', '/vehicles', 'VehicleController@index'],
    ['GET', '/vehicle-consultations', 'VehicleConsultationController@index'],
    ['GET', '/payments', 'PaymentController@index'],
    ['GET', '/payments/{id}', 'PaymentController@index'],
    ['GET', '/payments/{id}/status', 'PaymentController@status'],
    ['POST', '/sepay/webhook', 'PaymentController@webhook'],
    ['GET', '/cancellation-policies', 'CancellationPolicyController@index'],
];
