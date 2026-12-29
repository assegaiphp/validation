<?php


namespace Tests\Unit;

use Assegai\Validation\Attributes\IsEmail;
use Assegai\Validation\Attributes\IsNotEmpty;
use Assegai\Validation\Attributes\IsOptional;
use Assegai\Validation\Mock\IncompleteInvalidMockDTO;
use Assegai\Validation\Mock\IncompleteValidMockDto;
use Assegai\Validation\Mock\InvalidMockDto;
use Assegai\Validation\Mock\ValidMockDto;
use Assegai\Validation\Validator;
use ReflectionException;
use ReflectionProperty;
use Tests\Support\UnitTester;

class ValidatorCest
{
  protected ?Validator $validator = null;
  public function _before(UnitTester $I)
  {
    $this->validator = new Validator();
  }

  // tests

  /**
   * @throws ReflectionException
   */
  public function checkTheValidateMethod(UnitTester $I): void
  {
    $value = 'assegai@gmail.com';
    $I->assertTrue($this->validator->validate($value, 'required|email'));

    $value = 'this is an exceptionally long string';
    $I->assertFalse($this->validator->validate($value, 'maxLength:10'));

    $this->validator = new Validator();
    $I->assertTrue($this->validator->validate($value, 'maxLength:100'));
  }

  /**
   * @throws ReflectionException
   */
  public function checkTheValidateclassMethod(UnitTester $I): void
  {
    $validDto = new ValidMockDto();
    $invalidDto = new InvalidMockDto();
    $incompleteValidDto = new IncompleteValidMockDto();
    $incompleteInvalidDto = new IncompleteInvalidMockDTO();

    $I->assertTrue($this->validator->validateClass($validDto));
    $I->assertTrue($this->validator->validateClass($incompleteValidDto));
    $I->assertFalse($this->validator->validateClass($invalidDto));
    $I->assertFalse($this->validator->validateClass($incompleteInvalidDto));
  }

  public function validateTheSuppliedInstanceOnEveryCall(UnitTester $I): void
  {
    $dto = new IncompleteValidMockDto();
    $dto->email = 'incomplete';
    $errors = [];
    $I->assertFalse(Validator::validateClass($dto, $errors));
    $I->assertSame(['Input must be a valid email address.'], $errors);
    $dto->email = 'updated@example.com';
    $I->assertTrue(Validator::validateClass($dto));
    $I->assertTrue(Validator::validateClass(IncompleteValidMockDto::class));
    $I->assertFalse(Validator::validateClass(IncompleteInvalidMockDTO::class));
  }

  public function validateInheritedPropertiesWithoutCreatingAnotherObject(UnitTester $I): void
  {
    $dto = new class('invalid') extends IncompleteValidMockDto {
      public function __construct(string $address)
      {
        $this->email = $address;
      }
    };
    $I->assertFalse(Validator::validateClass($dto));
    $dto->email = 'changed@example.com';
    $I->assertTrue(Validator::validateClass($dto));
    $I->assertTrue(Validator::validateClass($dto::class));
  }

  public function validateClassDefaultsOnEachDeclaringClass(UnitTester $I): void
  {
    $dto = new class extends IncompleteValidMockDto {
      #[IsEmail] public string $secondary = 'second@example.com';

      public function __construct()
      {
        $this->email = 'invalid';
      }
    };

    $I->assertTrue(Validator::validateClass($dto::class));
    $I->assertFalse(Validator::validateClass($dto));
    $dto->email = 'valid@example.com';
    $dto->secondary = 'invalid';
    $I->assertFalse(Validator::validateClass($dto));
  }

  public function validateBackedGetterValuesBeforeStorageIsInitialized(UnitTester $I): void
  {
    $dto = new class {
      public int $reads = 0;

      #[IsEmail, IsNotEmpty]
      public string $email {
        get {
          ++$this->reads;
          return $this->email ?? 'valid@example.com';
        }
      }
    };

    $I->assertTrue(Validator::validateClass($dto));
    $I->assertSame(1, $dto->reads);
    $dto->email = 'invalid';
    $I->assertFalse(Validator::validateClass($dto));
    $I->assertSame(2, $dto->reads);
  }

  public function validateOptionalBackedGetterWhenItReturnsAValue(UnitTester $I): void
  {
    $dto = new class {
      #[IsEmail, IsOptional]
      public ?string $email {
        get => $this->email ?? 'invalid';
      }
    };

    $I->assertFalse(Validator::validateClass($dto));
    $dto->email = 'valid@example.com';
    $I->assertTrue(Validator::validateClass($dto));
  }

  public function validatePromotedAndOptionalProperties(UnitTester $I): void
  {
    $dto = new class('valid@example.com') {
      #[IsEmail, IsOptional]
      public ?string $alternative;

      public function __construct(#[IsEmail] public readonly string $email) {}
    };
    $I->assertTrue(Validator::validateClass($dto));
    $dto->alternative = null;
    $I->assertTrue(Validator::validateClass($dto));
    $dto->alternative = '';
    $I->assertFalse(Validator::validateClass($dto));
    $dto->alternative = 'valid@example.com';
    $I->assertTrue(Validator::validateClass($dto));
  }

  public function validateTheSamePropertyValueForAllItsRules(UnitTester $I): void
  {
    $dto = new class {
      public int $reads = 0;
      #[IsNotEmpty, IsEmail]
      public string $email {
        get {
          ++$this->reads;
          return 'valid@example.com';
        }
      }
    };
    $I->assertTrue(Validator::validateClass($dto));
    $I->assertSame(1, $dto->reads);
  }

  public function validateUninitializedRequiredValues(UnitTester $I): void
  {
    $dto = new class {
      #[IsEmail]
      public string $email;
    };
    $errors = [];
    $I->assertFalse(Validator::validateClass($dto, $errors));
    $I->assertCount(1, $errors);
    $dto->email = 'valid@example.com';
    $I->assertTrue(Validator::validateClass($dto));
  }

  public function instantiateClassDefaultsOnceWhenNeeded(UnitTester $I): void
  {
    $dto = new class {
      public static int $calls = 0;
      #[IsEmail] public string $primary = 'first@example.com';
      #[IsEmail] public string $secondary = 'second@example.com';

      public function __construct()
      {
        ++self::$calls;
      }
    };
    $calls = $dto::$calls;
    $I->assertTrue(Validator::validateClass($dto));
    $I->assertSame($calls, $dto::$calls);
    $I->assertTrue(Validator::validateClass($dto::class));
    $I->assertSame($calls + 1, $dto::$calls);
  }

  public function preserveProtectedValidationHelpers(UnitTester $I): void
  {
    $validator = new class extends Validator {
      public function checkHelpers(ReflectionProperty $property, UnitTester $I): void
      {
        $currentErrors = $legacyErrors = [];
        $I->assertTrue(self::hasValidationAttributes($property));
        $I->assertTrue(self::propertyHasValidationAttributes($property));
        $I->assertFalse(self::validateProperty($property, null, $currentErrors));
        $I->assertFalse(self::propertyPasses($property, $legacyErrors));
        $I->assertSame($currentErrors, $legacyErrors);
      }
    };
    $validator->checkHelpers(new ReflectionProperty(IncompleteInvalidMockDTO::class, 'notArray'), $I);
  }

  /**
   * @throws ReflectionException
   */
  public function checkThePassesMethod(UnitTester $I): void
  {
    $value = 'this is an exceptionally long string';
    $I->assertTrue($this->validator->validate($value, 'maxLength:100'));
    $I->assertTrue($this->validator->passes());
  }

  /**
   * @throws ReflectionException
   */
  public function checkTheFailsMethod(UnitTester $I): void
  {
    $value = 'this is an exceptionally long string';
    $I->assertFalse($this->validator->validate($value, 'maxLength:10'));
    $I->assertTrue($this->validator->fails());
  }

  /**
   * @throws ReflectionException
   */
  public function checkTheGeterrorsMethod(UnitTester $I): void
  {
    $value = 'this is an exceptionally long string';
    $I->assertFalse($this->validator->validate($value, 'maxLength:10'));
    $I->assertNotEmpty($this->validator->getErrors());
  }
}
