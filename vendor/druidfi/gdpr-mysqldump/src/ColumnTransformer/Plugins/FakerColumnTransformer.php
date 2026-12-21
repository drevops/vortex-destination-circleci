<?php

namespace druidfi\GdprDump\ColumnTransformer\Plugins;

use Faker\Factory;
use Faker\Generator;
use Faker\UniqueGenerator;
use druidfi\GdprDump\ColumnTransformer\ColumnTransformer;
use druidfi\GdprDump\ColumnTransformer\ColumnTransformEvent;
use ReflectionClass;
use ReflectionException;
use ReflectionMethod;

class FakerColumnTransformer extends ColumnTransformer
{
    private static Generator $generator;

    // Keyed by 'table.column', so each unique column draws from its own pool.
    private static array $uniqueGenerators = [];

    // These are kept for backward compatibility
    private static array $formatterTransformerMap = [
        'longText' => 'paragraph',
        'number' => 'randomNumber',
        'randomText' => 'sentence',
        'text' => 'sentence',
        'uri' => 'url',
    ];

    protected function getSupportedFormatters(): array
    {
        return array_keys(self::$formatterTransformerMap);
    }

    /**
     * @throws ReflectionException
     */
    public function __construct()
    {
        if (!isset(self::$generator)) {
            self::$generator = Factory::create();

            foreach (self::$generator->getProviders() as $provider) {
                $clazz = new ReflectionClass($provider);
                $methods = $clazz->getMethods(ReflectionMethod::IS_PUBLIC);

                foreach ($methods as $m) {
                    if (strpos($m->name, '__') === 0) continue;
                    self::$formatterTransformerMap[$m->name] = $m->name;
                }
            }
        }
    }

    public function __invoke(ColumnTransformEvent $event)
    {
        $expression = $event->getExpression();

        if (empty($expression['unique']) || !in_array($expression['formatter'], $this->getSupportedFormatters())) {
            parent::__invoke($event);

            return;
        }

        $key = $event->getTable() . '.' . $event->getColumn();
        self::$uniqueGenerators[$key] ??= new UniqueGenerator(self::$generator);

        $event->setReplacementValue((string) self::$uniqueGenerators[$key]->format(self::$formatterTransformerMap[$expression['formatter']]));
    }

    public function getValue($expression): string
    {
        return self::$generator->format(self::$formatterTransformerMap[$expression['formatter']]);
    }
}
