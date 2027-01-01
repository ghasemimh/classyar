<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');

Router::get('', 'my@index', ['auth' => true]);
Router::get('my', 'my@index', ['auth' => true]);
Router::get('dashboard', 'dashboard@index', ['can' => 'dashboard.view']);

// ورود و خروج (LTI 1.3)
Router::get('login', 'lti@landing', ['public' => true]);
Router::post('login', 'lti@passwordLogin', ['public' => true]);
Router::get('login/emergency', 'lti@emergency', ['public' => true]);
Router::post('login/emergency', 'lti@emergencyLogin', ['public' => true]);
Router::get('lti/login', 'lti@login', ['public' => true]);
Router::post('lti/login', 'lti@login', ['public' => true]);
Router::post('lti/launch', 'lti@launch', ['public' => true]);
Router::post('logout', 'lti@logout', ['auth' => true]);


Router::get('category', 'categories@index', ['can' => 'catalog.view']);
Router::post('category/new', 'categories@store', ['can' => 'catalog.manage']);
Router::post('category/edit/{id}', 'categories@update', ['can' => 'catalog.manage']);
Router::post('category/delete/{id}', 'categories@delete', ['can' => 'catalog.manage']);



Router::get('room', 'rooms@index', ['can' => 'catalog.view']);
Router::post('room/new', 'rooms@store', ['can' => 'catalog.manage']);
Router::post('room/edit/{id}', 'rooms@update', ['can' => 'catalog.manage']);
Router::post('room/delete/{id}', 'rooms@delete', ['can' => 'catalog.manage']);



Router::get('course', 'courses@index', ['can' => 'catalog.view']);
Router::post('course/new', 'courses@store', ['can' => 'catalog.manage']);
Router::post('course/edit/{id}', 'courses@update', ['can' => 'catalog.manage']);
Router::post('course/delete/{id}', 'courses@delete', ['can' => 'catalog.manage']);



Router::get('teacher/show/{id}', 'teachers@index', ['can' => 'teachers.view']);
Router::get('teacher/show', 'teachers@index', ['can' => 'teachers.view']);
Router::get('teacher', 'teachers@index', ['can' => 'teachers.view']);
Router::get('panel', 'teachers@dashboard', ['can' => 'teacher.panel']);
Router::get('classroom/{id}', 'teachers@classView', ['can' => 'teacher.panel']);
Router::get('classroom/{id}/csv', 'teachers@classCsv', ['can' => 'teacher.panel']);
Router::get('teacher/edit/{id}', 'teachers@edit', ['can' => 'teachers.manage']);
Router::get('teacher/edit', 'teachers@edit', ['can' => 'teachers.manage']);
Router::post('teacher/edit/{id}', 'teachers@update', ['can' => 'teachers.manage']);
Router::post('teacher/edit_times', 'teachers@editTimes', ['can' => 'teachers.manage']);
Router::post('teacher/assign_course', 'teachers@assignCourse', ['can' => 'teachers.manage']);
Router::post('teacher/remove_course', 'teachers@removeCourse', ['can' => 'teachers.manage']);
Router::get('prints', 'teachers@printList', ['can' => 'teacher.panel']);
Router::get('prints/class/{id}', 'teachers@printClassList', ['can' => 'teacher.panel']);
Router::get('prints/{id}', 'teachers@printList', ['can' => 'teacher.panel']);
Router::get('teacher/print', 'teachers@printList', ['can' => 'teacher.panel']);
Router::get('teacher/print/class/{id}', 'teachers@printClassList', ['can' => 'teacher.panel']);
Router::get('teacher/print/{id}', 'teachers@printList', ['can' => 'teacher.panel']);

Router::get('term', 'terms@index', ['can' => 'terms.view']);
Router::get('term/show/{id}', 'terms@index', ['can' => 'terms.view']);
Router::get('term/show', 'terms@index', ['can' => 'terms.view']);
Router::post('term/new', 'terms@store', ['can' => 'terms.manage']);
Router::post('term/edit/{id}', 'terms@update', ['can' => 'terms.manage']);
Router::post('term/delete/{id}', 'terms@delete', ['can' => 'terms.manage']);
Router::get('term/windows/{id}', 'terms@windows', ['can' => 'terms.manage']);
Router::post('term/windows/{id}', 'terms@saveWindows', ['can' => 'terms.manage']);
Router::post('term/context/reset', 'terms@resetContext', ['auth' => true]);
Router::post('term/context/{id}', 'terms@switchContext', ['auth' => true]);

Router::get('program', 'program@index', ['can' => 'program.view']);
Router::get('program/transfer', 'program@transfer', ['can' => 'program.manage']);
Router::post('program/transfer', 'program@doTransfer', ['can' => 'program.manage']);
Router::get('program/export', 'program@exportCsv', ['can' => 'program.manage']);
Router::post('program/new', 'program@store', ['can' => 'program.manage']);
Router::post('program/edit/{id}', 'program@update', ['can' => 'program.manage']);
Router::post('program/delete/{id}', 'program@delete', ['can' => 'program.manage']);
Router::post('program/sync_moodle', 'program@syncMoodle', ['can' => 'program.manage']);
Router::post('program/sync_moodle_teachers', 'program@syncMoodleTeachers', ['can' => 'program.manage']);
Router::post('program/sync_moodle_students', 'program@syncMoodleStudents', ['can' => 'program.manage']);

Router::get('sync', 'sync@index', ['can' => 'sync.view']);
Router::get('sync/data', 'sync@data', ['can' => 'sync.view']);
Router::post('sync/run', 'sync@run', ['can' => 'sync.manage']);
Router::post('sync/run_bulk', 'sync@runBulk', ['can' => 'sync.manage']);
Router::post('sync/delete', 'sync@delete', ['can' => 'sync.manage']);
Router::get('sync/drift', 'sync@drift', ['can' => 'sync.view']);
Router::post('sync/drift/unenrol', 'sync@driftUnenrol', ['can' => 'sync.manage']);

// بازخورد دانش‌آموزان
Router::post('feedback/window', 'classfeedback@window', ['can' => 'settings.manage']);
Router::post('feedback/submit', 'classfeedback@submit', ['can' => 'enroll.student']);

Router::get('enroll/admin', 'enrolls@admin', ['can' => 'enroll.admin']);
Router::get('enroll/admin/export', 'enrolls@exportAdminCsv', ['can' => 'enroll.admin']);
Router::get('enroll/admin/student/{id}', 'enrolls@adminStudent', ['can' => 'enroll.admin']);
Router::post('enroll/admin/student/{id}', 'enrolls@adminStudent', ['can' => 'enroll.admin']);
Router::get('enroll/admin/student/{id}/{time}', 'enrolls@adminStudent', ['can' => 'enroll.admin']);
Router::post('enroll/admin/student/{id}/{time}', 'enrolls@adminStudent', ['can' => 'enroll.admin']);
Router::post('enroll/prerequisite/request', 'enrolls@requestPrerequisite', ['can' => 'enroll.student']);
Router::post('enroll/admin/prerequisite/{id}', 'enrolls@decidePrerequisite', ['can' => 'enroll.admin']);
Router::get('enroll', 'enrolls@index', ['can' => 'enroll.student']);
Router::post('enroll', 'enrolls@index', ['can' => 'enroll.student']);
Router::get('enroll/{time}', 'enrolls@index', ['can' => 'enroll.student']);
Router::post('enroll/{time}', 'enrolls@index', ['can' => 'enroll.student']);



Router::get('users', 'users@index', ['can' => 'users.view']);
Router::get('users/unregistered', 'users@showUnregisteredMdlUsers', ['can' => 'users.view']);
Router::post('users/add', 'users@addUser', ['can' => 'users.manage']);
Router::post('users/add_bulk', 'users@addUsersBulk', ['can' => 'users.manage']);
Router::post('users/role', 'users@changeRole', ['can' => 'users.manage']);
Router::post('users/suspend', 'users@toggleSuspend', ['can' => 'users.manage']);
Router::post('users/bulk', 'users@bulkUpdate', ['can' => 'users.manage']);
Router::post('users/impersonate', 'impersonate@start', ['can' => 'users.impersonate']);
Router::post('impersonate/stop', 'impersonate@stop', ['auth' => true]);

Router::get('students', 'students@index', ['can' => 'students.view']);
Router::get('students/cohort', 'students@cohortReport', ['can' => 'users.manage']);
Router::post('students/cohort', 'students@cohortFix', ['can' => 'users.manage']);
Router::post('students/edit/{id}', 'students@update', ['can' => 'students.edit']);


Router::get('finance', 'finance@index', ['can' => 'finance.view']);
Router::get('finance/invoices', 'finance@invoices', ['can' => 'finance.view']);
Router::get('finance/invoice/{id}', 'finance@invoice', ['can' => 'finance.view']);
Router::get('finance/csv', 'finance@csv', ['can' => 'finance.view']);
Router::post('finance/sms', 'finance@sms', ['can' => 'finance.sms']);

Router::get('appearance', 'appearance@index', ['auth' => true]);
Router::post('appearance/save', 'appearance@save', ['auth' => true]);
Router::post('appearance/reset', 'appearance@reset', ['auth' => true]);
Router::get('brand/{kind}', 'brand@show', ['public' => true]);
Router::get('font/{id}', 'fonts@show', ['public' => true]);

Router::get('permissions', 'access@index', ['can' => 'permissions.manage']);
Router::post('permissions', 'access@save', ['can' => 'permissions.manage']);

Router::get('backups', 'backups@index', ['can' => 'backups.manage']);
Router::post('backups/create', 'backups@create', ['can' => 'backups.manage']);
Router::post('backups/settings', 'backups@settings', ['can' => 'backups.manage']);
Router::get('backups/download/{id}', 'backups@download', ['can' => 'backups.manage']);
Router::post('backups/restore/{id}', 'backups@restore', ['can' => 'backups.manage']);
Router::post('backups/delete/{id}', 'backups@delete', ['can' => 'backups.manage']);

Router::get('activity', 'activitylogs@index', ['can' => 'activity.view']);
Router::get('activity/data', 'activitylogs@data', ['can' => 'activity.view']);
Router::get('sync/errors', 'activitylogs@syncErrors', ['can' => 'sync.view']);
Router::post('sync/errors/dismiss', 'activitylogs@dismissError', ['can' => 'sync.manage']);
Router::post('sync/errors/clear', 'activitylogs@clearErrors', ['can' => 'sync.manage']);

Router::get('health', 'diagnostics@index', ['can' => 'health.view']);
Router::post('health/network', 'diagnostics@network', ['can' => 'health.view']);
Router::post('health/fix', 'diagnostics@fix', ['can' => 'health.view']);
Router::post('health/log/clear', 'diagnostics@clearLog', ['can' => 'health.view']);

Router::get('notifications', 'notifications@index', ['auth' => true]);
Router::get('notifications/poll', 'notifications@poll', ['auth' => true]);
Router::get('notifications/list', 'notifications@data', ['auth' => true]);
Router::post('notifications/read', 'notifications@read', ['auth' => true]);
Router::post('notifications/read-all', 'notifications@readAll', ['auth' => true]);
Router::post('notifications/send', 'notifications@send', ['can' => 'notifications.send']);

Router::get('messages', 'messages@index', ['auth' => true]);
Router::get('messages/conversations', 'messages@conversations', ['auth' => true]);
Router::get('messages/thread', 'messages@thread', ['auth' => true]);
Router::get('messages/poll', 'messages@poll', ['auth' => true]);
Router::post('messages/send', 'messages@send', ['auth' => true]);
Router::post('messages/read', 'messages@read', ['auth' => true]);

Router::get('search', 'search@index', ['auth' => true]);
Router::post('tour/seen', 'tour@seen', ['auth' => true]);

Router::get('settings', 'settings@index', ['can' => 'settings.view']);
Router::post('settings', 'settings@index', ['can' => 'settings.manage']);


