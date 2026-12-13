<?php

/*
 * Sprint 7C: payments and GST. HQ changes the seller details, trial and switches on
 * HQ → Payments and packages; these are the starting values.
 */
return [
    'trial_days' => 7,
    'sac' => '999293', // Commercial training and coaching services, 18% GST
    'gst_pct' => 18,
    'invoice_prefix' => 'MVA',
    'grace_days' => 3,
    // Web addresses the checkout page may return to (the student web app), comma separated.
    'web_return_origins' => env('STUDENT_WEB_ORIGINS', 'http://localhost:8081'), // a failed renewal keeps access this many days while Razorpay retries
    'seller' => [
        'legal_name' => 'MCSpoorthi IT Solutions Private Limited',
        'trade_name' => 'Mayura Consultancy Services',
        'address' => '',
        'gstin' => '',
        'state' => 'Karnataka',
        'email' => '',
    ],
    // GST state codes (place of supply).
    'states' => [
        'Jammu and Kashmir' => '01', 'Himachal Pradesh' => '02', 'Punjab' => '03', 'Chandigarh' => '04', 'Uttarakhand' => '05',
        'Haryana' => '06', 'Delhi' => '07', 'Rajasthan' => '08', 'Uttar Pradesh' => '09', 'Bihar' => '10', 'Sikkim' => '11',
        'Arunachal Pradesh' => '12', 'Nagaland' => '13', 'Manipur' => '14', 'Mizoram' => '15', 'Tripura' => '16', 'Meghalaya' => '17',
        'Assam' => '18', 'West Bengal' => '19', 'Jharkhand' => '20', 'Odisha' => '21', 'Chhattisgarh' => '22', 'Madhya Pradesh' => '23',
        'Gujarat' => '24', 'Dadra and Nagar Haveli and Daman and Diu' => '26', 'Maharashtra' => '27', 'Karnataka' => '29', 'Goa' => '30',
        'Lakshadweep' => '31', 'Kerala' => '32', 'Tamil Nadu' => '33', 'Puducherry' => '34', 'Andaman and Nicobar Islands' => '35',
        'Telangana' => '36', 'Andhra Pradesh' => '37', 'Ladakh' => '38',
    ],
];
