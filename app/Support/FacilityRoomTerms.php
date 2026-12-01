<?php

namespace App\Support;

class FacilityRoomTerms
{
    public static function current(): array
    {
        $saved = \Illuminate\Support\Facades\DB::table('facility_room_terms_versions')->latest('id')->first();
        return $saved ? ['title' => $saved->title, 'subtitle' => $saved->subtitle, 'body' => $saved->body, 'version' => $saved->version, 'format' => $saved->format] : [
            'title' => 'Terms and Conditions of Room Reservation',
            'subtitle' => 'Please read to the bottom before agreeing and submitting your reservation.',
            'body' => trim(file_get_contents(resource_path('room-use-terms.txt'))),
            'version' => hash('sha256', trim(file_get_contents(resource_path('room-use-terms.txt')))),
            'format' => 'text',
        ];
    }

    public static function text(): string
    {
        return self::current()['body'];
    }

    public static function version(): string
    {
        return self::current()['version'];
    }

    public static function cleanHtml(string $html): string
    {
        return trim(\Mews\Purifier\Facades\Purifier::clean($html, [
            'HTML.Allowed' => 'p,div,br,strong,b,em,i,u,s,h2,h3,ul,ol,li,blockquote',
            'AutoFormat.AutoParagraph' => false, 'AutoFormat.RemoveEmpty' => false,
        ]));
    }

    public static function html(array $terms): string
    {
        if (($terms['format'] ?? 'text') === 'html') return self::cleanHtml($terms['body']);
        $html = '';
        foreach (explode("\n", $terms['body']) as $rawLine) {
            $line = trim($rawLine);
            if ($line === '' || $line === 'TERMS AND CONDITIONS') continue;
            $heading = str_starts_with($rawLine, '* ');
            if (str_starts_with($line, '* ')) $line = substr($line, 2);
            $tag = $heading ? 'h3' : 'p';
            $html .= '<'.$tag.'>'.e($line).'</'.$tag.'>';
        }
        return $html;
    }
}
