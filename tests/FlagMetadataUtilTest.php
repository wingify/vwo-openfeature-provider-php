<?php

/**
 * Copyright 2024-2026 Wingify Software Pvt. Ltd.
 *
 * Licensed under the Apache License, Version 2.0 (the "License");
 * you may not use this file except in compliance with the License.
 * You may obtain a copy of the License at
 *
 *    http://www.apache.org/licenses/LICENSE-2.0
 *
 * Unless required by applicable law or agreed to in writing, software
 * distributed under the License is distributed on an "AS IS" BASIS,
 * WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
 * See the License for the specific language governing permissions and
 * limitations under the License.
 */

declare(strict_types=1);

namespace WingifyOpenFeatureProvider\Tests;

use PHPUnit\Framework\TestCase;
use WingifyOpenFeatureProvider\Constants\ProviderConstants;
use WingifyOpenFeatureProvider\Tests\Helpers\FlagFactory;
use WingifyOpenFeatureProvider\Utils\FlagMetadataUtil;

/**
 * Unit tests for {@see FlagMetadataUtil}.
 */
final class FlagMetadataUtilTest extends TestCase
{
    /**
     * Builds metadata containing both sessionId and uuid when present.
     */
    public function testBuildsSessionIdAndUuid(): void
    {
        $flag = FlagFactory::create(sessionId: 42, uuid: 'uuid-1');

        self::assertSame(
            ['sessionId' => 42, 'uuid' => 'uuid-1'],
            FlagMetadataUtil::build($flag)
        );
    }

    /**
     * Omits an empty uuid from the metadata map.
     */
    public function testOmitsEmptyUuid(): void
    {
        $flag = FlagFactory::create(sessionId: 1, uuid: '');

        self::assertSame(['sessionId' => 1], FlagMetadataUtil::build($flag));
    }

    /**
     * Returns an empty map when the flag has no session metadata.
     */
    public function testReturnsEmptyWhenNoMetadata(): void
    {
        $flag = FlagFactory::create();

        self::assertSame([], FlagMetadataUtil::build($flag));
    }

    /**
     * Adds the validationError metadata key for validation failures.
     */
    public function testWithValidationErrorAddsMetadataKey(): void
    {
        self::assertSame(
            [ProviderConstants::VALIDATION_ERROR_METADATA_KEY => 'context is required'],
            FlagMetadataUtil::withValidationError('context is required')
        );
    }
}
