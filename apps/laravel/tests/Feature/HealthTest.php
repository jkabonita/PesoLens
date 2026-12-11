<?php

namespace Tests\Feature;

use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_process_liveness_does_not_require_seeded_data(): void
    {
        $this->get('/up')->assertOk();
    }
}
