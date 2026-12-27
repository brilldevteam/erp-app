<?php

namespace App\Support;

/**
 * Mail errors are shown to users in the statement and scheduled-report logs. SMTP messages can carry the mail
 * host, IP addresses, email addresses and sometimes the user name, so they are shortened and those parts are
 * replaced before the text is stored.
 */
class MailErrorText
{
    public static function clean(?string $message): string
    {
        $text = (string) $message;
        $text = preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[address]', $text);
        $text = preg_replace('/\b\d{1,3}(?:\.\d{1,3}){3}(?::\d+)?\b/', '[ip]', $text);
        $text = preg_replace('/\b(?:[a-z0-9-]+\.)+(?:com|net|org|io|qa|lk|co|uk|info|biz)(?::\d+)?\b/i', '[host]', $text);
        $text = preg_replace('/(user(?:name)?|password|pass|auth\w*)\s*[:=]\s*\S+/i', '$1: [hidden]', $text);
        $text = trim(preg_replace('/\s+/', ' ', $text));

        return mb_substr($text !== '' ? $text : __('The email could not be sent.'), 0, 300);
    }
}
