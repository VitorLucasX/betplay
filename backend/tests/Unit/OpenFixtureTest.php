<?php

namespace Tests\Unit;

use App\Services\Betting\OpenFixture;
use PHPUnit\Framework\TestCase;

class OpenFixtureTest extends TestCase
{
    public function test_original_api_status_codes_decide_if_a_match_can_be_bet(): void
    {
        $this->assertSame('scheduled', OpenFixture::fromShort('NS'));
        $this->assertSame('scheduled', OpenFixture::fromShort('TBD'));
        $this->assertSame('live', OpenFixture::fromShort('1H'));
        $this->assertSame('live', OpenFixture::fromShort('HT'));
        $this->assertSame('live', OpenFixture::fromShort('LIVE'));
        $this->assertSame('finished', OpenFixture::fromShort('FT'));
        $this->assertSame('finished', OpenFixture::fromShort('AET'));
        $this->assertSame('finished', OpenFixture::fromShort('PEN'));
        $this->assertSame('cancelled', OpenFixture::fromShort('CANC'));
        $this->assertSame('cancelled', OpenFixture::fromShort('ABD'));
        $this->assertSame('cancelled', OpenFixture::fromShort('AWD'));
        $this->assertSame('cancelled', OpenFixture::fromShort('WO'));
        $this->assertSame('postponed', OpenFixture::fromShort('PST'));
        $this->assertSame('suspended', OpenFixture::fromShort('SUSP'));
        $this->assertSame('unavailable', OpenFixture::fromShort(''));
        $this->assertSame('unavailable', OpenFixture::fromShort('???'));
    }
}
