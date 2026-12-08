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

namespace WingifyOpenFeatureProvider\Tests\Helpers;

use wingify\Utils\GetFlagResultUtil;
use wingify\WingifyClient;

/**
 * PHPUnit test double for {@see WingifyClient} with a no-op constructor.
 */
final class WingifyClientTestDouble extends WingifyClient
{
  /** @var list<array{0: string, 1: array<string, mixed>}> */
  public array $getFlagCalls = [];

  private GetFlagResultUtil $flag;

  private ?\Throwable $getFlagError;

  /**
   * @param GetFlagResultUtil|null $flag Flag result returned by getFlag()
   * @param \Throwable|null $getFlagError Optional error thrown by getFlag()
   */
  public function __construct(?GetFlagResultUtil $flag = null, ?\Throwable $getFlagError = null)
  {
    $this->flag = $flag ?? FlagFactory::create();
    $this->getFlagError = $getFlagError;
  }

  /**
   * Replaces the flag result returned by subsequent getFlag() calls.
   */
  public function setFlag(GetFlagResultUtil $flag): void
  {
    $this->flag = $flag;
  }

  /**
   * Records the call and returns the configured flag result or throws.
   *
   * @param mixed $context
   */
  public function getFlag(string $featureKey, $context)
  {
    $this->getFlagCalls[] = [$featureKey, is_array($context) ? $context : []];

    if ($this->getFlagError !== null) {
      throw $this->getFlagError;
    }

    return $this->flag;
  }
}
