<?php

namespace App\Services\Site;

use Illuminate\Validation\ValidationException;

/**
 * The page builder's blocks (Sprint 8B). Each block has a fixed template and a list of fields HQ
 * can edit. The eight designed blocks of the locked v4 landing page keep their artwork and item
 * counts; the general blocks build new pages. Text is plain (escaped on output), links must be
 * http(s), "/" paths or mailto/tel, and illustrations are cleaned SVG.
 *
 * Field types: text, textarea, url, image, svg, list (with "item" fields; "fixed" = exact count).
 */
class Blocks
{
    public const THEMES = [
        'ink' => ['label' => 'Mayura ink', 'about' => 'Deep ink with peacock teal and gold: the landing page look'],
        'lagoon' => ['label' => 'Lagoon light', 'about' => 'Light mist sections with lagoon accents: calm and readable'],
        'dawn' => ['label' => 'Gold dawn', 'about' => 'Warm gold accents for announcements and offers'],
    ];

    public static function all(): array
    {
        $t = fn ($label, $max = 160) => ['type' => 'text', 'label' => $label, 'max' => $max];
        $a = fn ($label, $max = 600) => ['type' => 'textarea', 'label' => $label, 'max' => $max];

        return [
            'hero_carousel' => ['label' => 'Hero (three slides)', 'designed' => true, 'fields' => [
                'slides' => ['type' => 'list', 'label' => 'Slides', 'fixed' => 3, 'item' => [
                    'kicker' => $t('Small line above'), 'title' => $t('Headline', 90), 'title_em' => $t('Headline highlight (optional)', 60),
                    'lead' => $a('Lead', 320), 'cta' => $t('Button', 40), 'more' => $t('Second link', 40), 'note' => $t('Small note under buttons', 140),
                ]],
            ]],
            'why_join' => ['label' => 'Why join (exams and gains)', 'designed' => true, 'fields' => [
                'title' => $t('Title', 120), 'sub' => $a('Lead', 300),
                'exams' => ['type' => 'list', 'label' => 'Exams', 'fixed' => 3, 'item' => ['name' => $t('Exam', 40), 'what' => $a('What it covers', 160), 'opens' => $t('Opens the door to', 80)]],
                'gains' => ['type' => 'list', 'label' => 'What students gain', 'fixed' => 6, 'item' => ['title' => $t('Gain', 70), 'text' => $a('Detail', 160)]],
            ]],
            'learning_loop' => ['label' => 'Learning loop (four steps)', 'designed' => true, 'fields' => [
                'title' => $t('Title', 120), 'sub' => $a('Lead', 300),
                'steps' => ['type' => 'list', 'label' => 'Steps', 'fixed' => 4, 'item' => ['label' => $t('Verb', 30), 'title' => $t('Step title', 90), 'text' => $a('Step text', 360)]],
            ]],
            'student_day' => ['label' => 'A student\'s day', 'designed' => true, 'fields' => [
                'title' => $t('Title', 120), 'sub' => $a('Lead', 300),
                'moments' => ['type' => 'list', 'label' => 'Moments', 'fixed' => 4, 'item' => ['time' => $t('Time', 12), 'title' => $t('Moment', 90), 'text' => $a('Text', 200)]],
            ]],
            'made_for_village' => ['label' => 'Made for the village', 'designed' => true, 'fields' => [
                'title' => $t('Title', 120), 'lead' => $a('Lead', 400),
                'facts' => ['type' => 'list', 'label' => 'Facts', 'fixed' => 4, 'item' => ['title' => $t('Fact', 70), 'text' => $a('Detail', 220)]],
            ]],
            'teachers' => ['label' => 'AI teachers', 'designed' => true, 'fields' => [
                'title' => $t('Title', 120), 'sub' => $a('Lead', 300),
                'chat_q' => $t('Sample student question', 120), 'chat_a' => $a('Sample AI teacher answer', 240),
                'list' => ['type' => 'list', 'label' => 'Teachers', 'fixed' => 5, 'item' => [
                    'initial' => $t('Initial', 2), 'name' => $t('Name', 30), 'subject' => $t('Subject', 30), 'benefit' => $t('What they do for you', 120), 'tribute' => $t('Named after', 120),
                ]],
                'note' => $a('Note (AI teachers named after the scholars)', 300),
            ]],
            'parents' => ['label' => 'Parents on WhatsApp', 'designed' => true, 'fields' => [
                'title' => $t('Title', 120), 'lead' => $a('Lead', 400),
                'example' => $a('Example message (one line each)', 300), 'reply' => $t('Example parent reply', 80),
            ]],
            'final_cta' => ['label' => 'Final call to action', 'designed' => true, 'fields' => [
                'title' => $t('Title', 100), 'lead' => $a('Lead', 300), 'android' => $t('Android button', 40), 'web' => $t('Web button', 40),
                'partners_title' => $t('Partners title', 80), 'partners_text' => $a('Partners text', 300), 'partners_cta' => $t('Partners button', 40),
            ]],
            'text_section' => ['label' => 'Text section', 'designed' => false, 'fields' => [
                'title' => $t('Title', 120), 'body' => $a('Text (blank line between paragraphs)', 4000),
            ]],
            'feature_grid' => ['label' => 'Feature grid', 'designed' => false, 'fields' => [
                'title' => $t('Title', 120), 'sub' => $a('Lead', 300),
                'items' => ['type' => 'list', 'label' => 'Features', 'min' => 1, 'max' => 9, 'item' => ['title' => $t('Feature', 70), 'text' => $a('Detail', 220)]],
            ]],
            'image_text' => ['label' => 'Picture and text', 'designed' => false, 'fields' => [
                'title' => $t('Title', 120), 'body' => $a('Text', 1200), 'image' => ['type' => 'image', 'label' => 'Picture (upload)'],
                'illustration' => ['type' => 'svg', 'label' => 'Or an illustration (AI draft, SVG)'], 'alt' => $t('Describe the picture (for screen readers)', 160),
                'side' => ['type' => 'choice', 'label' => 'Picture on the', 'options' => ['left' => 'Left', 'right' => 'Right']],
            ]],
            'faq' => ['label' => 'Questions and answers', 'designed' => false, 'fields' => [
                'title' => $t('Title', 120),
                'items' => ['type' => 'list', 'label' => 'Questions', 'min' => 1, 'max' => 20, 'item' => ['q' => $t('Question', 160), 'a' => $a('Answer', 800)]],
            ]],
            // Sprint 9B: the partner application form (fields are fixed; only the words around it are edited).
            'partner_apply' => ['label' => 'Partner application form', 'designed' => false, 'fields' => [
                'title' => $t('Title', 120), 'lead' => $a('Lead', 400), 'button' => $t('Button', 40), 'thanks' => $a('Thank-you message', 300),
                // Sprint 11D: the sponsor page opens the form with "Sponsor" already chosen.
                'kind' => ['type' => 'choice', 'label' => 'Applicant type', 'options' => ['any' => 'Let them choose', 'sponsor' => 'Sponsor (company CSR, foundation or donor)']],
            ]],
            'cta_band' => ['label' => 'Call to action band', 'designed' => false, 'fields' => [
                'title' => $t('Title', 100), 'lead' => $a('Lead', 300), 'button' => $t('Button', 40), 'url' => ['type' => 'url', 'label' => 'Button link'],
            ]],
        ];
    }

    public static function types(): array
    {
        return array_keys(self::all());
    }

    /** Cleans and checks a block's data against its fields; unknown fields are dropped. */
    public static function clean(string $type, array $data, string $path = 'blocks'): array
    {
        $def = self::all()[$type] ?? throw ValidationException::withMessages([$path => "Unknown block type {$type}."]);

        return self::cleanFields($def['fields'], $data, $path);
    }

    private static function cleanFields(array $fields, array $data, string $path): array
    {
        $out = [];
        foreach ($fields as $name => $f) {
            $v = $data[$name] ?? null;
            $here = "{$path}.{$name}";
            $out[$name] = match ($f['type']) {
                'text' => self::text($v, $f['max'], $here, false),
                'textarea' => self::text($v, $f['max'], $here, true),
                'url' => self::url($v, $here),
                'image' => is_string($v) && preg_match('#^/storage/site/[A-Za-z0-9/_\-.]+\.(webp|png|jpe?g)$#', $v) ? $v : null,
                'svg' => is_string($v) && $v !== '' ? Svg::clean($v) : null,
                'choice' => array_key_exists((string) $v, $f['options']) ? (string) $v : array_key_first($f['options']),
                'list' => self::list($f, is_array($v) ? array_values($v) : [], $here),
            };
        }

        return $out;
    }

    private static function list(array $f, array $items, string $path): array
    {
        if (isset($f['fixed']) && count($items) !== $f['fixed']) {
            throw ValidationException::withMessages([$path => "This part of the design has exactly {$f['fixed']} items."]);
        }
        if (count($items) < ($f['min'] ?? 0) || count($items) > ($f['max'] ?? 100)) {
            throw ValidationException::withMessages([$path => 'Between '.($f['min'] ?? 0).' and '.($f['max'] ?? 100).' items.']);
        }

        return array_map(fn ($item, $i) => self::cleanFields($f['item'], is_array($item) ? $item : [], "{$path}.{$i}"), $items, array_keys($items));
    }

    private static function text(mixed $v, int $max, string $path, bool $multiline): string
    {
        $s = trim(str_replace("\r", '', (string) $v));
        $s = $multiline ? $s : preg_replace('/\s+/', ' ', $s);
        if (mb_strlen($s) > $max) {
            throw ValidationException::withMessages([$path => "At most {$max} characters (now ".mb_strlen($s).').']);
        }

        return (string) $s;
    }

    private static function url(mixed $v, string $path): string
    {
        $s = trim((string) $v);
        if ($s !== '' && ! preg_match('#^(https?://[^\s<>"]+|/[^\s<>"]*|\#[A-Za-z0-9_-]*|mailto:[^\s<>"]+|tel:\+?[0-9 ]+)$#', $s)) {
            throw ValidationException::withMessages([$path => 'Use a web address (https://…), a page path (/about), mailto: or tel:.']);
        }

        return $s;
    }
}
