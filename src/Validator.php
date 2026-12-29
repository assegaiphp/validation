<?php

namespace Assegai\Validation;

use Assegai\Validation\Attributes\IsOptional;
use Assegai\Validation\Attributes\ValidationAttribute;
use Assegai\Validation\Interfaces\IValidationRule;
use Assegai\Validation\Rules\AlphaNumericValidationRule;
use Assegai\Validation\Rules\AlphaValidationRule;
use Assegai\Validation\Rules\BetweenValidationRule;
use Assegai\Validation\Rules\DomainNameValidationRule;
use Assegai\Validation\Rules\EmailValidationRule;
use Assegai\Validation\Rules\EqualToValidationRule;
use Assegai\Validation\Rules\InListValidationRule;
use Assegai\Validation\Rules\IntegerValidationRule;
use Assegai\Validation\Rules\MaxLengthValidationRule;
use Assegai\Validation\Rules\MaxValidationRule;
use Assegai\Validation\Rules\MinLengthValidationRule;
use Assegai\Validation\Rules\MinValidationRule;
use Assegai\Validation\Rules\NotEqualToValidationRule;
use Assegai\Validation\Rules\NotInListValidationRule;
use Assegai\Validation\Rules\NumericValidationRule;
use Assegai\Validation\Rules\RegexValidationRule;
use Assegai\Validation\Rules\RequiredValidationRule;
use Assegai\Validation\Rules\StringValidationRule;
use Assegai\Validation\Rules\URLValidationRule;
use PropertyHookType;
use ReflectionAttribute;
use ReflectionClass;
use ReflectionException;
use ReflectionProperty;

/**
 * Class Validator. This class is used to validate data against a set of rules.
 */
class Validator
{
  /**
   * @var string[] $errors
   */
  protected array $errors = [];

  /**
   * @var array|string[] $builtInRules The built-in validation rules.
   */
  protected readonly array $builtInRules;

  /**
   * Constructs a new instance of the Validator class.
   *
   * @var array|IValidationRule[] $rules The validation rules.
   */
  public function __construct(protected array $rules = [])
  {
    $this->builtInRules = [
      'alpha' => AlphaValidationRule::class,
      'alphaNum' => AlphaNumericValidationRule::class,
      'between' => BetweenValidationRule::class,
      'domain' => DomainNameValidationRule::class,
      'email' => EmailValidationRule::class,
      'equalTo' => EqualToValidationRule::class,
      'inList' => InListValidationRule::class,
      'integer' => IntegerValidationRule::class,
      'maxLength' => MaxLengthValidationRule::class,
      'max' => MaxValidationRule::class,
      'minLength' => MinLengthValidationRule::class,
      'min' => MinValidationRule::class,
      'notEqualTo' => NotEqualToValidationRule::class,
      'notInList' => NotInListValidationRule::class,
      'numeric' => NumericValidationRule::class,
      'regex' => RegexValidationRule::class,
      'required' => RequiredValidationRule::class,
      'string' => StringValidationRule::class,
      'url' => URLValidationRule::class,
    ];

    $this->rules = array_merge($this->builtInRules, $this->rules);
  }

  /**
   * Adds the given validation rule to the validator.
   *
   * @param string $name The name of the validation rule.
   * @param IValidationRule|callable|string $rule The validation rule to add.
   * @return void
   */
  public function addRule(string $name, IValidationRule|callable|string $rule): void
  {
    $this->rules[$name] = $rule;
  }

  /**
   * Adds the given validation rules to the validator.
   *
   * @param array $rules
   * @return void
   */
  public function addAllRules(array $rules): void
  {
    foreach ($rules as $name => $rule)
    {
      $this->addRule($name, $rule);
    }
  }

  /**
   * Validates the given data against each rule that has been registered.
   *
   * @param mixed $value The data to be checked.
   * @param string $rules A list of validation rules.
   *
   * @return bool Returns TRUE if all the rules check out, FALSE otherwise.
   * @throws ReflectionException
   */
  public function validate(mixed $value, string $rules = ''): bool
  {
    $effectiveRules = [];

    $ruleString = $rules;
    $rules = explode('|', $rules);
    foreach ($rules as $rule)
    {
      $ruleTokens = explode(':', $rule);
      if (!$ruleTokens)
      {
        continue;
      }
      $ruleName = $ruleTokens[0];
      $ruleArgs = (count($ruleTokens) > 1) ? array_slice($ruleTokens, 1) : [];

      if (isset($this->rules[$ruleName]))
      {
        $ruleToken = $this->rules[$ruleName];

        if (is_subclass_of($ruleToken, IValidationRule::class))
        {
          $ruleReflection = new ReflectionClass($this->rules[$ruleName]);
          /** @var IValidationRule $ruleInstance */
          $ruleInstance = $ruleReflection->newInstanceArgs($ruleArgs);

          $effectiveRules[$ruleName] = $ruleInstance;
        }
      }
    }

    /** @var IValidationRule $rule */
    foreach ($effectiveRules as $field => $rule)
    {
      if (!$rule->passes($value))
      {
        $this->errors[$field] = $rule->getErrorMessage();
      }
    }

    return $this->passes();
  }

  /**
   * Indicates whether validation was successful.
   *
   * @return bool Returns TRUE if all rule checks passed, otherwise FALSE.
   */
  public function passes(): bool
  {
    return empty($this->getErrors());
  }

  /**
   * Indicates whether any validation rule failed.
   *
   * @return bool Returns TRUE if any rule check failed, otherwise FALSE.
   */
  public function fails(): bool
  {
    return !empty($this->getErrors());
  }

  /**
   * Returns a list of validation errors that were encountered during the validation process.
   *
   * @return string[] Returns a list of validation errors that were encountered during the validation process.
   */
  public function getErrors(): array
  {
    return $this->errors;
  }

  /**
   * Validate the supplied object as it is. Pass a class name to validate its defaults.
   *
   * @param class-string|object $classOrObject
   * @param array $errors
   * @return bool
   * @throws ReflectionException
   */
  public static function validateClass(string|object $classOrObject, array &$errors = []): bool
  {
    $classReflection = new ReflectionClass($classOrObject);
    $defaults = [];

    foreach ($classReflection->getProperties(ReflectionProperty::IS_PUBLIC) as $property)
    {
      $instance = is_object($classOrObject) ? $classOrObject : null;
      if ($instance === null && !$property->isStatic() && self::hasValidationAttributes($property))
      {
        $owner = $property->getDeclaringClass();
        $instance = $defaults[$owner->getName()] ??= $owner->newInstance();
      }

      $propertyErrors = [];
      if (!self::validateProperty($property, $instance, $propertyErrors))
      {
        array_push($errors, ...$propertyErrors);
      }
    }

    return empty($errors);
  }

  /**
   * Determines whether the given property has validation attributes.
   *
   * @param ReflectionProperty $property The property to check.
   * @return bool Returns TRUE if the property has validation attributes, otherwise FALSE.
   */
  protected static function hasValidationAttributes(ReflectionProperty $property): bool
  {
    return $property->getAttributes(ValidationAttribute::class, ReflectionAttribute::IS_INSTANCEOF) !== [];
  }

  /** @deprecated Use hasValidationAttributes() instead. Scheduled for removal in 0.13.0. */
  protected static function propertyHasValidationAttributes(ReflectionProperty $property): bool
  {
    return self::hasValidationAttributes($property);
  }

  /** @deprecated Use validateProperty() instead. Scheduled for removal in 0.13.0. */
  protected static function propertyPasses(ReflectionProperty $property, array &$errors = []): bool
  {
    return self::validateProperty($property, null, $errors);
  }

  /**
   * Validates the given property.
   *
   * @param ReflectionProperty $property The property to validate.
   * @param object|null $instance The supplied DTO, or null to validate the declaring class defaults.
   * @param string[] $errors The list of errors.
   * @return bool Returns TRUE if the property passes validation, otherwise FALSE.
   */
  protected static function validateProperty(ReflectionProperty $property, ?object $instance = null, array &$errors = []): bool
  {
    $errors = [];
    $attributes = $property->getAttributes(ValidationAttribute::class, ReflectionAttribute::IS_INSTANCEOF);
    if (!$attributes)
    {
      return true;
    }

    if (!$property->isStatic())
    {
      $instance ??= $property->getDeclaringClass()->newInstance();
    }
    $value = $property->hasHook(PropertyHookType::Get) || $property->isInitialized($instance)
      ? $property->getValue($instance)
      : null;

    if ($value === null && $property->getAttributes(IsOptional::class, ReflectionAttribute::IS_INSTANCEOF))
    {
      return true;
    }

    foreach ($attributes as $attribute)
    {
      $validator = $attribute->newInstance();
      if ($validator instanceof IsOptional)
      {
        continue;
      }
      $rule = $validator->getRule();
      if (!$rule->passes($value))
      {
        $errors[] = $rule->getErrorMessage();
      }
    }

    return empty($errors);
  }
}
