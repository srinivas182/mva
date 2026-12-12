<?php

namespace Tests\Unit;

use App\Support\TextFingerprint;
use PHPUnit\Framework\TestCase;

class TextFingerprintTest extends TestCase
{
    public function test_formatting_does_not_change_the_fingerprint(): void
    {
        $this->assertSame(TextFingerprint::hash('Find  the IMAGE distance!'), TextFingerprint::hash('find the image distance'));
    }

    public function test_similarity_separates_rewording_from_new_questions(): void
    {
        $a = 'An object is placed 20 cm in front of a convex lens of focal length 10 cm. Find the image distance.';
        $b = 'An object is placed 20 cm in front of a convex lens of focal length 10 cm. Find the distance of the image.';
        $c = 'Which organelle is known as the powerhouse of the cell?';
        $this->assertGreaterThan(0.6, TextFingerprint::similarity($a, $b));
        $this->assertLessThan(0.1, TextFingerprint::similarity($a, $c));
    }
}
