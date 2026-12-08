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

use OpenFeature\implementation\flags\Attributes;
use OpenFeature\implementation\flags\EvaluationContext;
use OpenFeature\interfaces\provider\ErrorCode;
use OpenFeature\interfaces\provider\Reason;
use OpenFeature\interfaces\provider\ResolutionDetails;
use PHPUnit\Framework\TestCase;
use WingifyOpenFeatureProvider\Constants\ProviderConstants;
use WingifyOpenFeatureProvider\Tests\Helpers\FlagFactory;
use WingifyOpenFeatureProvider\Tests\Helpers\RecordingLogger;
use WingifyOpenFeatureProvider\Tests\Helpers\WingifyClientTestDouble;
use WingifyOpenFeatureProvider\Tests\Helpers\WingifyClientWithoutGetFlagTestDouble;
use WingifyOpenFeatureProvider\WingifyProvider;

/**
 * Unit tests for {@see WingifyProvider} flag resolution and context mapping.
 */
final class WingifyProviderTest extends TestCase
{
  /**
   * Builds a basic evaluation context with a targeting key.
   */
  private function userContext(): EvaluationContext
  {
    return new EvaluationContext('user-123');
  }

  /**
   * Builds an evaluation context that selects a Wingify variable by key.
   */
  private function variableContext(string $variableKey = 'color'): EvaluationContext
  {
    return new EvaluationContext('user-123', new Attributes(['key' => $variableKey]));
  }

  /**
   * Asserts a resolve call failed validation and returned the default.
   *
   * @param mixed $expectedValue
   */
  private function assertValidationFailure(
    ResolutionDetails $details,
    $expectedValue,
    string $expectedMessage
  ): void {
    self::assertSame($expectedValue, $details->getValue());
    self::assertNotNull($details->getError());
    self::assertSame($expectedMessage, $details->getError()->getResolutionErrorMessage());
  }


  /**
   * Rejects constructor arguments that are not WingifyClient instances.
   */
  public function testConstructorRejectsNonWingifyClient(): void
  {
    $this->expectException(\TypeError::class);

    $client = new class {
      public function getFlag(string $featureKey, $context): void
      {
      }
    };

    new WingifyProvider($client);
  }

  /**
   * Rejects clients that do not expose getFlag().
   */
  public function testConstructorRejectsClientWithoutGetFlag(): void
  {
    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage('requires an initialized Wingify client with getFlag()');

    new WingifyProvider(WingifyClientWithoutGetFlagTestDouble::create());
  }

  /**
   * Accepts a valid initialized Wingify client.
   */
  public function testConstructorAcceptsValidClient(): void
  {
    $client = new WingifyClientTestDouble();
    $provider = new WingifyProvider($client);

    self::assertSame($client, $provider->getClient());
  }

  /**
   * Exposes the Wingify provider name via OpenFeature metadata.
   */
  public function testMetadataUsesProviderName(): void
  {
    $provider = new WingifyProvider(new WingifyClientTestDouble());

    self::assertSame(ProviderConstants::PROVIDER_NAME, $provider->getMetadata()->getName());
  }

  /**
   * Starts with an empty hooks list.
   */
  public function testHooksAreEmptyByDefault(): void
  {
    $provider = new WingifyProvider(new WingifyClientTestDouble());

    self::assertSame([], $provider->getHooks());
  }

  /**
   * Data provider for empty/blank flag-key validation cases.
   *
   * @return array<string, array{0: callable(WingifyProvider): ResolutionDetails, 1: mixed}>
   */
  public function emptyFlagKeyProvider(): array
  {
    $context = new EvaluationContext('user-123');

    return [
      'boolean empty' => [
        static function (WingifyProvider $provider) use ($context): ResolutionDetails {
          return $provider->resolveBooleanValue('', false, $context);
        },
        false,
      ],
      'boolean blank' => [
        static function (WingifyProvider $provider) use ($context): ResolutionDetails {
          return $provider->resolveBooleanValue('   ', false, $context);
        },
        false,
      ],
      'string empty' => [
        static function (WingifyProvider $provider) use ($context): ResolutionDetails {
          return $provider->resolveStringValue('', 'fallback', $context);
        },
        'fallback',
      ],
      'integer empty' => [
        static function (WingifyProvider $provider) use ($context): ResolutionDetails {
          return $provider->resolveIntegerValue('', 0, $context);
        },
        0,
      ],
      'float empty' => [
        static function (WingifyProvider $provider) use ($context): ResolutionDetails {
          return $provider->resolveFloatValue('', 0.0, $context);
        },
        0.0,
      ],
      'object empty' => [
        static function (WingifyProvider $provider) use ($context): ResolutionDetails {
          return $provider->resolveObjectValue('', [], $context);
        },
        [],
      ],
    ];
  }

  /**
   * Rejects empty or blank flag keys for every resolve method.
   *
   * @dataProvider emptyFlagKeyProvider
   * @param mixed $expectedDefault
   */
  public function testResolveMethodsRejectEmptyFlagKey(callable $resolve, $expectedDefault): void
  {
    $client = new WingifyClientTestDouble();
    $provider = new WingifyProvider($client);

    $details = $resolve($provider);

    $this->assertValidationFailure($details, $expectedDefault, 'flagKey must not be empty');
    self::assertCount(0, $client->getFlagCalls);
  }


  /**
   * Boolean resolve without a variable key uses feature enabled state.
   */
  public function testResolveBooleanWithoutVariableKeyUsesIsEnabled(): void
  {
    $client = new WingifyClientTestDouble(FlagFactory::create(enabled: true));
    $provider = new WingifyProvider($client);

    $details = $provider->resolveBooleanValue('flag', false, $this->userContext());

    self::assertTrue($details->getValue());
    self::assertSame(Reason::TARGETING_MATCH, $details->getReason());
  }

  /**
   * Boolean resolve returns false when the feature is off.
   */
  public function testResolveBooleanWhenFeatureOffReturnsFalse(): void
  {
    $client = new WingifyClientTestDouble(FlagFactory::create(enabled: false));
    $provider = new WingifyProvider($client);

    $details = $provider->resolveBooleanValue('flag', true, $this->userContext());

    self::assertFalse($details->getValue());
    self::assertSame(Reason::DISABLED, $details->getReason());
  }

  /**
   * Boolean resolve returns a boolean variable when key is set.
   */
  public function testResolveBooleanWithBooleanVariableKey(): void
  {
    $client = new WingifyClientTestDouble(FlagFactory::create(variables: ['on' => true]));
    $provider = new WingifyProvider($client);
    $context = new EvaluationContext('user-123', new Attributes(['key' => 'on']));

    $details = $provider->resolveBooleanValue('flag', false, $context);

    self::assertTrue($details->getValue());
    self::assertSame(Reason::TARGETING_MATCH, $details->getReason());
  }


  /**
   * Boolean resolve returns the default when the variable type mismatches.
   */
  public function testResolveBooleanWithWrongVariableTypeReturnsDefault(): void
  {
    $client = new WingifyClientTestDouble(FlagFactory::create(variables: ['on' => 'not-bool']));
    $provider = new WingifyProvider($client);
    $context = new EvaluationContext('user-123', new Attributes(['key' => 'on']));

    $details = $provider->resolveBooleanValue('flag', false, $context);

    self::assertFalse($details->getValue());
    self::assertSame(Reason::DEFAULT, $details->getReason());
  }

  /**
   * Object resolve returns the default when the variable is not JSON/object.
   */
  public function testResolveObjectWithWrongVariableTypeReturnsDefault(): void
  {
    $default = ['fallback' => true];
    $client = new WingifyClientTestDouble(FlagFactory::create(variables: ['config' => 'not-json']));
    $provider = new WingifyProvider($client);
    $context = new EvaluationContext('user-123', new Attributes(['key' => 'config']));

    $details = $provider->resolveObjectValue('flag', $default, $context);

    self::assertSame($default, $details->getValue());
    self::assertSame(Reason::DEFAULT, $details->getReason());
  }


  /**
   * String resolve returns the variable value for the given key.
   */
  public function testResolveStringWithVariableKeyReturnsVariableValue(): void
  {
    $client = new WingifyClientTestDouble(FlagFactory::create(variables: ['color' => 'red']));
    $provider = new WingifyProvider($client);

    $details = $provider->resolveStringValue('flag', 'blue', $this->variableContext('color'));

    self::assertSame('red', $details->getValue());
    self::assertSame(Reason::TARGETING_MATCH, $details->getReason());
  }

  /**
   * String resolve returns the default when no variable key is set.
   */
  public function testResolveStringWithoutVariableKeyReturnsDefault(): void
  {
    $client = new WingifyClientTestDouble(FlagFactory::create(variables: ['color' => 'red']));
    $provider = new WingifyProvider($client);

    $details = $provider->resolveStringValue('flag', 'fallback', $this->userContext());

    self::assertSame('fallback', $details->getValue());
    self::assertSame(Reason::DEFAULT, $details->getReason());
  }

  /**
   * String resolve returns the default when the variable key is missing.
   */
  public function testResolveStringWithMissingVariableKeyReturnsDefault(): void
  {
    $client = new WingifyClientTestDouble(FlagFactory::create());
    $provider = new WingifyProvider($client);

    $details = $provider->resolveStringValue('flag', 'blue', $this->variableContext('color'));

    self::assertSame('blue', $details->getValue());
    self::assertSame(Reason::DEFAULT, $details->getReason());
  }

  /**
   * Integer resolve returns the variable value for the given key.
   */
  public function testResolveIntegerWithVariableKey(): void
  {
    $client = new WingifyClientTestDouble(FlagFactory::create(variables: ['count' => 7]));
    $provider = new WingifyProvider($client);
    $context = new EvaluationContext('user-123', new Attributes(['key' => 'count']));

    $details = $provider->resolveIntegerValue('flag', 0, $context);

    self::assertSame(7, $details->getValue());
  }

  /**
   * Integer resolve returns the default for a non-integer variable.
   */
  public function testResolveIntegerRejectsNonIntegerVariable(): void
  {
    $client = new WingifyClientTestDouble(FlagFactory::create(variables: ['count' => true]));
    $provider = new WingifyProvider($client);
    $context = new EvaluationContext('user-123', new Attributes(['key' => 'count']));

    $details = $provider->resolveIntegerValue('flag', 3, $context);

    self::assertSame(3, $details->getValue());
    self::assertSame(Reason::DEFAULT, $details->getReason());
  }

  /**
   * Float resolve coerces integer SDK values to float.
   */
  public function testResolveFloatCoercesIntegerToFloat(): void
  {
    $client = new WingifyClientTestDouble(FlagFactory::create(variables: ['ratio' => 2]));
    $provider = new WingifyProvider($client);
    $context = new EvaluationContext('user-123', new Attributes(['key' => 'ratio']));

    $details = $provider->resolveFloatValue('flag', 0.0, $context);

    self::assertSame(2.0, $details->getValue());
  }

  /**
   * Float resolve returns a float variable value.
   */
  public function testResolveFloatWithFloatVariable(): void
  {
    $client = new WingifyClientTestDouble(FlagFactory::create(variables: ['ratio' => 0.5]));
    $provider = new WingifyProvider($client);
    $context = new EvaluationContext('user-123', new Attributes(['key' => 'ratio']));

    $details = $provider->resolveFloatValue('flag', 0.0, $context);

    self::assertSame(0.5, $details->getValue());
  }

  /**
   * Float resolve returns the default for a boolean variable.
   */
  public function testResolveFloatRejectsBooleanVariable(): void
  {
    $client = new WingifyClientTestDouble(FlagFactory::create(variables: ['ratio' => true]));
    $provider = new WingifyProvider($client);
    $context = new EvaluationContext('user-123', new Attributes(['key' => 'ratio']));

    $details = $provider->resolveFloatValue('flag', 1.1, $context);

    self::assertSame(1.1, $details->getValue());
    self::assertSame(Reason::DEFAULT, $details->getReason());
  }


  /**
   * Object resolve without a key returns all flag variables.
   */
  public function testResolveObjectWithoutVariableKeyReturnsAllVariables(): void
  {
    $payload = ['enabled' => true];
    $client = new WingifyClientTestDouble(FlagFactory::create(variables: ['config' => $payload, 'label' => 'x']));
    $provider = new WingifyProvider($client);

    $details = $provider->resolveObjectValue('flag', [], $this->userContext());

    self::assertSame(['config' => $payload, 'label' => 'x'], $details->getValue());
  }

  /**
   * Object resolve with a key returns the JSON variable value.
   */
  public function testResolveObjectWithVariableKeyReturnsJsonVariable(): void
  {
    $payload = ['enabled' => true];
    $client = new WingifyClientTestDouble(FlagFactory::create(variables: ['config' => $payload]));
    $provider = new WingifyProvider($client);
    $context = new EvaluationContext('user-123', new Attributes(['key' => 'config']));

    $details = $provider->resolveObjectValue('flag', [], $context);

    self::assertSame($payload, $details->getValue());
  }

  /**
   * Object resolve returns the default when the variable key is missing.
   */
  public function testResolveObjectWithMissingVariableKeyReturnsDefault(): void
  {
    $default = ['k' => 'v'];
    $client = new WingifyClientTestDouble(FlagFactory::create());
    $provider = new WingifyProvider($client);
    $context = new EvaluationContext('user-123', new Attributes(['key' => 'missing']));

    $details = $provider->resolveObjectValue('flag', $default, $context);

    self::assertSame($default, $details->getValue());
    self::assertSame(Reason::DEFAULT, $details->getReason());
  }

  /**
   * Object resolve without a key returns an empty variables map when none exist.
   */
  public function testResolveObjectWithoutVariableKeyReturnsEmptyVariablesMap(): void
  {
    $default = ['fallback' => true];
    $client = new WingifyClientTestDouble(FlagFactory::create(variables: []));
    $provider = new WingifyProvider($client);

    $details = $provider->resolveObjectValue('flag', $default, $this->userContext());

    self::assertSame([], $details->getValue());
  }


  /**
   * Successful details include session metadata and TARGETING_MATCH reason.
   */
  public function testResolutionDetailsIncludeFlagMetadata(): void
  {
    $client = new WingifyClientTestDouble(FlagFactory::create(sessionId: 99, uuid: 'u-1'));
    $provider = new WingifyProvider($client);

    $details = $provider->resolveBooleanValue('flag', false, $this->userContext());

    self::assertSame(['sessionId' => 99, 'uuid' => 'u-1'], $details->getMetadata());
    self::assertSame(Reason::TARGETING_MATCH, $details->getReason());
  }


  /**
   * Forwards targetingKey to Wingify context id.
   */
  public function testGetFlagReceivesTargetingKeyAsId(): void
  {
    $client = new WingifyClientTestDouble();
    $provider = new WingifyProvider($client);

    $provider->resolveBooleanValue('my-flag', false, $this->userContext());

    self::assertSame('my-flag', $client->getFlagCalls[0][0]);
    self::assertSame('user-123', $client->getFlagCalls[0][1]['id']);
  }

  /**
   * Accepts attribute id as the Wingify user id.
   */
  public function testGetFlagReceivesIdAttributeAsUserId(): void
  {
    $client = new WingifyClientTestDouble();
    $provider = new WingifyProvider($client);
    $context = new EvaluationContext(null, new Attributes(['id' => 'attr-user']));

    $provider->resolveBooleanValue('flag', false, $context);

    self::assertSame('attr-user', $client->getFlagCalls[0][1]['id']);
  }

  /**
   * Accepts nested user.id as the Wingify user id.
   */
  public function testGetFlagReceivesUserIdAttributeAsUserId(): void
  {
    $client = new WingifyClientTestDouble();
    $provider = new WingifyProvider($client);
    $context = new EvaluationContext(null, new Attributes([
      'user' => ['id' => 'nested-user'],
    ]));

    $provider->resolveBooleanValue('flag', false, $context);

    self::assertSame('nested-user', $client->getFlagCalls[0][1]['id']);
  }

  /**
   * Rejects whitespace-only id attributes the same way as blank targetingKey.
   */
  public function testWhitespaceOnlyIdAttributeIsRejected(): void
  {
    $client = new WingifyClientTestDouble();
    $provider = new WingifyProvider($client);
    $context = new EvaluationContext(null, new Attributes(['id' => '   ']));

    $details = $provider->resolveBooleanValue('flag', true, $context);

    $this->assertValidationFailure($details, true, 'context targetingKey must be a string');
    self::assertSame(Reason::ERROR, $details->getReason());
    self::assertCount(0, $client->getFlagCalls);
  }

  /**
   * Forwards customVariables into the Wingify context.
   */
  public function testGetFlagForwardsCustomVariables(): void
  {
    $client = new WingifyClientTestDouble();
    $provider = new WingifyProvider($client);
    $context = new EvaluationContext('user-123', new Attributes([
      'customVariables' => ['name' => 'Ashley'],
    ]));

    $provider->resolveBooleanValue('flag', false, $context);

    self::assertSame(['name' => 'Ashley'], $client->getFlagCalls[0][1]['customVariables']);
  }

  /**
   * Maps customAttributes onto Wingify customVariables.
   */
  public function testGetFlagMapsCustomAttributesToCustomVariables(): void
  {
    $client = new WingifyClientTestDouble();
    $provider = new WingifyProvider($client);
    $context = new EvaluationContext('user-123', new Attributes([
      'customAttributes' => ['plan' => 'pro'],
    ]));

    $provider->resolveBooleanValue('flag', false, $context);

    self::assertSame(['plan' => 'pro'], $client->getFlagCalls[0][1]['customVariables']);
  }


  /**
   * SDK failures return the default with a GENERAL error and ERROR reason.
   */
  public function testGetFlagFailureReturnsDefaultWithGeneralError(): void
  {
    $client = new WingifyClientTestDouble(null, new \RuntimeException('network'));
    $provider = new WingifyProvider($client);

    $details = $provider->resolveBooleanValue('flag', false, $this->userContext());

    self::assertFalse($details->getValue());
    self::assertNotNull($details->getError());
    self::assertTrue($details->getError()->getResolutionErrorCode()->equals(ErrorCode::GENERAL()));
    self::assertSame(Reason::ERROR, $details->getReason());
  }

  /**
   * Rejects a null evaluation context.
   */
  public function testResolveRejectsNullContext(): void
  {
    $client = new WingifyClientTestDouble();
    $provider = new WingifyProvider($client);

    $details = $provider->resolveBooleanValue('flag', true, null);

    $this->assertValidationFailure($details, true, 'context is required');
    self::assertSame(Reason::ERROR, $details->getReason());
    self::assertSame(
      [ProviderConstants::VALIDATION_ERROR_METADATA_KEY => 'context is required'],
      $details->getMetadata()
    );
    self::assertCount(0, $client->getFlagCalls);
  }

  /**
   * Rejects an empty targeting key when no alternate user id is present.
   */
  public function testResolveRejectsEmptyTargetingKey(): void
  {
    $client = new WingifyClientTestDouble();
    $provider = new WingifyProvider($client);

    $details = $provider->resolveBooleanValue('flag', true, new EvaluationContext(''));

    $this->assertValidationFailure($details, true, 'context targetingKey must not be empty');
    self::assertCount(0, $client->getFlagCalls);
  }

  /**
   * Rejects a non-object default value for object resolve.
   */
  public function testResolveObjectRejectsNonObjectDefaultValue(): void
  {
    $client = new WingifyClientTestDouble();
    $provider = new WingifyProvider($client);

    /** @phpstan-ignore-next-line intentional invalid default for guard test */
    $details = $provider->resolveObjectValue('flag', 'not-an-object', $this->userContext());

    $this->assertValidationFailure(
      $details,
      'not-an-object',
      'defaultValue must be of type ' . ProviderConstants::DEFAULT_VALUE_TYPE_OBJECT
    );
    self::assertCount(0, $client->getFlagCalls);
  }

  /**
   * Logs validation failures through the PSR logger.
   */
  public function testValidationFailureIsLoggedToPsrLogger(): void
  {
    $logger = new RecordingLogger();
    $provider = new WingifyProvider(new WingifyClientTestDouble());
    $provider->setLogger($logger);

    $provider->resolveBooleanValue('flag', true, null);

    self::assertCount(1, $logger->entries);
    self::assertSame('error', $logger->entries[0]['level']);
    self::assertSame(
      '[' . ProviderConstants::PROVIDER_NAME . '] context is required',
      $logger->entries[0]['message']
    );
  }
}