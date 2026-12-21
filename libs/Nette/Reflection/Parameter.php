<?php

/**
 * This file is part of the Nette Framework (http://nette.org)
 *
 * Copyright (c) 2004, 2011 David Grudl (http://davidgrudl.com)
 *
 * For the full copyright and license information, please view
 * the file license.txt that was distributed with this source code.
 */

namespace Nette\Reflection;

use Nette,
	Nette\ObjectMixin;



/**
 * Reports information about a method's parameter.
 *
 * @author     David Grudl
 * @property-read ClassType $class
 * @property-read string $className
 * @property-read ClassType $declaringClass
 * @property-read Method $declaringFunction
 * @property-read string $name
 * @property-read bool $passedByReference
 * @property-read bool $array
 * @property-read int $position
 * @property-read bool $optional
 * @property-read bool $defaultValueAvailable
 * @property-read mixed $defaultValue
 */
class Parameter extends \ReflectionParameter
{
	/** @var mixed */
	private $function;


	public function __construct($function, $parameter)
	{
		parent::__construct($this->function = $function, $parameter);
	}



	/**
	 * @return ClassType
	 */
	#[\ReturnTypeWillChange]
	public function getClass()
	{
		$type = parent::getType();
		if ($type instanceof \ReflectionNamedType && !$type->isBuiltin()) {
			return new ClassType($type->getName());
		} elseif ($type instanceof \ReflectionUnionType) {
			foreach ($type->getTypes() as $item) {
				if (!$item->isBuiltin()) {
					return new ClassType($item->getName());
				}
			}
		}
		return NULL;
	}



	/**
	 * @return string
	 */
	#[\ReturnTypeWillChange]
	public function getClassName()
	{
		return ($tmp = Nette\Utils\Strings::match($this, '#>\s+([a-z0-9_\\\\]+)#i')) ? $tmp[1] : NULL;
	}



	/**
	 * @return ClassType
	 */
	#[\ReturnTypeWillChange]
	public function getDeclaringClass()
	{
		return ($ref = parent::getDeclaringClass()) ? new ClassType($ref->getName()) : NULL;
	}



	/**
	 * @return Method | FunctionReflection
	 */
	#[\ReturnTypeWillChange]
	public function getDeclaringFunction()
	{
		return is_array($this->function)
			? new Method($this->function[0], $this->function[1])
			: new GlobalFunction($this->function);
	}



	public function __toString()
	{
		return 'Parameter $' . parent::getName() . ' in ' . $this->getDeclaringFunction();
	}



	/********************* Nette\LegacyObject behaviour ****************d*g**/



	/**
	 * @return ClassType
	 */
	#[\ReturnTypeWillChange]
	public static function getReflection()
	{
		return new ClassType(get_called_class());
	}



	#[\ReturnTypeWillChange]
	public function __call($name, $args)
	{
		return ObjectMixin::call($this, $name, $args);
	}



	#[\ReturnTypeWillChange]
	public function &__get($name)
	{
		return ObjectMixin::get($this, $name);
	}



	#[\ReturnTypeWillChange]
	public function __set($name, $value)
	{
		return ObjectMixin::set($this, $name, $value);
	}



	#[\ReturnTypeWillChange]
	public function __isset($name)
	{
		return ObjectMixin::has($this, $name);
	}



	#[\ReturnTypeWillChange]
	public function __unset($name)
	{
		ObjectMixin::remove($this, $name);
	}

}
