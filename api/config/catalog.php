<?php

return [
    'logo_directory' => env('COSTBD_UPLOAD_DIR') ?: public_path('uploads'),
    'search_aliases' => [
        'ফোন'=>'phone','মোবাইল'=>'phone','আইফোন'=>'iphone','স্যামসাং'=>'samsung',
        'ল্যাপটপ'=>'laptop','অডিও'=>'audio','ঘড়ি'=>'watch','ঘড়ি'=>'watch',
        'ট্যাবলেট'=>'tablet','গৃহস্থালি'=>'appliances','যন্ত্রপাতি'=>'appliances',
        'ফ্যাশন'=>'fashion','সৌন্দর্যচর্চা'=>'beauty','ইয়ারফোন'=>'earphone',
        'হেডফোন'=>'headphone','জিবি'=>'gb','অ্যাপল'=>'apple',
    ],
];
