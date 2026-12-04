<?php
declare(strict_types=1);

return [
    ['GET', '/', 'HomeController@index'],
    ['GET', '/login', 'AuthController@showLogin'], ['POST', '/login', 'AuthController@login'],
    ['GET', '/forgot-password', 'AuthController@showForgotPassword'], ['POST', '/forgot-password', 'AuthController@requestPasswordReset'],
    ['GET', '/forgot-password/verify', 'AuthController@showPasswordResetOtp'], ['POST', '/forgot-password/verify', 'AuthController@verifyPasswordResetOtp'],
    ['POST', '/forgot-password/resend-otp', 'AuthController@resendPasswordResetOtp'],
    ['GET', '/forgot-password/reset', 'AuthController@showNewPasswordForm'], ['POST', '/forgot-password/reset', 'AuthController@updatePasswordFromReset'],
    ['GET', '/register', 'AuthController@showRegister'], ['POST', '/register', 'AuthController@register'],
    ['GET', '/register/verify', 'AuthController@showVerifyRegistration'], ['POST', '/register/verify', 'AuthController@verifyRegistration'],
    ['POST', '/register/resend-otp', 'AuthController@resendRegistrationOtp'],
    ['POST', '/logout', 'AuthController@logout'],
    ['GET', '/auth/google/start', 'GoogleAuthController@start'],
    ['GET', '/auth/google/callback', 'GoogleAuthController@callback'],
    ['POST', '/account/google/link', 'GoogleAuthController@startLink'],
    ['GET', '/tours', 'TourController@index'], ['GET', '/tour/{id}', 'TourController@show'],
    ['GET', '/admin/dashboard', 'AdminController@index'],
    // Bộ khung các module; chỉ bật sau khi schema tương ứng được xác nhận.
    ['GET', '/staff/dashboard', 'StaffController@index'],
    ['GET', '/account', 'AccountController@index'],
    ['GET', '/categories', 'CategoryController@index'],
    ['GET', '/destinations', 'DestinationController@index'],
    ['GET', '/departures', 'DepartureController@index'],
    ['GET', '/bookings', 'BookingController@index'],
    ['GET', '/passengers', 'PassengerController@index'],
    ['GET', '/vehicles', 'VehicleController@index'],
    ['GET', '/vehicle-consultations', 'VehicleConsultationController@index'],
    ['GET', '/payments', 'PaymentController@index'],
    ['GET', '/cancellation-policies', 'CancellationPolicyController@index'],
];
