<?php

/*
|--------------------------------------------------------------------------
| Messages
|--------------------------------------------------------------------------
|
| Default wording of every email and SMS the platform sends. Platform admins may replace the
| subject, body and SMS text of each one from the admin API; a reset brings these back.
|
| `channels` says where a message goes. `body` is Markdown rendered into the email layout: a
| paragraph that is only a link becomes a button. `args` lists the :placeholders it may use.
|
*/

return [
    'footnote' => 'You are receiving this message because you are registered on :app_name.',

    'copyright' => '©:year :app_name, All Rights Reserved.',

    'templates' => [
        'send_code::verify-phone' => [
            'label' => 'Phone sign-in and verification code',
            'channels' => ['sms'],
            'args' => ['code', 'duration', 'app_name', 'firstname'],
            'sms' => 'Your :app_name code is :code. It expires in :duration. Do not share it.',
        ],

        'send_code::verify' => [
            'label' => 'Email verification code',
            'channels' => ['mail'],
            'args' => ['firstname', 'code', 'duration', 'label', 'app_name', 'app_url', 'type', 'token'],
            'subject' => 'Verify your account on :app_name',
            'body' => <<<'MD'
                Hello :firstname,

                You created an account on **:app_name**. Use the code or the button below to verify your :label.

                ## :code

                [Verify account](:app_url/account/verify/:type?token=:token)

                The code expires in :duration. If this wasn't you, you can ignore this email.
                MD,
        ],

        'send_code::reset' => [
            'label' => 'Password reset code',
            'channels' => ['mail', 'sms'],
            'args' => ['firstname', 'code', 'duration', 'app_name', 'app_url', 'token'],
            'subject' => 'Reset your :app_name password',
            'body' => <<<'MD'
                Hello :firstname,

                We received a request to reset the password of your :app_name account. Use the code or the button below.

                ## :code

                [Reset password](:app_url/reset/password?token=:token)

                The code expires in :duration. If you didn't ask for this, no action is needed.
                MD,
            'sms' => 'Your :app_name password reset code is :code. It expires in :duration.',
        ],

        'send_verified' => [
            'label' => 'Account verified welcome',
            'channels' => ['mail', 'sms'],
            'args' => ['firstname', 'label', 'app_name', 'app_url'],
            'subject' => 'Welcome to :app_name',
            'body' => <<<'MD'
                Hello :firstname,

                Your :app_name account :label is verified. Welcome aboard.

                [Get started](:app_url/login)
                MD,
            'sms' => 'Hello :firstname, your :app_name account is verified. Welcome aboard.',
        ],

        'signup_invite' => [
            'label' => 'Sign-up invite',
            'channels' => ['mail'],
            'args' => ['email', 'inviter', 'workspace', 'link', 'code', 'expires', 'app_name', 'app_url'],
            'subject' => 'You are invited to join :workspace on :app_name',
            'body' => <<<'MD'
                Hello,

                :inviter invited you to create an account on **:app_name** and join :workspace.

                [Create your account](:link)

                Sign up with :email. The invite expires on :expires and works once.
                MD,
        ],

        'send_report' => [
            'label' => 'Export ready',
            'channels' => ['mail'],
            'args' => ['form_name', 'period', 'link', 'ttl', 'mailto', 'app_name'],
            'subject' => 'Your :form_name export is ready',
            'body' => <<<'MD'
                Your :period export of :form_name is ready.

                [Download export](:link)

                For your security the link expires in :ttl and works once. Questions? Write to :mailto.
                MD,
        ],
    ],
];
