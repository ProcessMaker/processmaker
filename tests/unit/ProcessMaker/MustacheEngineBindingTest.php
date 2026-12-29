<?php

namespace ProcessMaker;

use ProcessMaker\Bpmn\MustacheOptions;
use ProcessMaker\Models\MustacheExpressionEvaluator;
use ProcessMaker\Models\ProcessRequest;
use Tests\TestCase;

class MustacheEngineBindingTest extends TestCase
{
    public function testContainerEngineDoesNotInvokeArrayCallablesFromContext()
    {
        MustacheCallableProbe::$called = false;

        $engine = app(\Mustache_Engine::class);
        $rendered = $engine->render('{{#payload}}{{.}}{{/payload}}', [
            'payload' => [MustacheCallableProbe::class, 'markCalled'],
        ]);

        $this->assertFalse(MustacheCallableProbe::$called);
        $this->assertStringNotContainsString('invoked', $rendered);
    }

    public function testContainerForcesStrictCallablesEvenIfCallerDisablesThem()
    {
        MustacheCallableProbe::$called = false;

        $engine = app(\Mustache_Engine::class, [
            'strict_callables' => false,
        ]);
        $rendered = $engine->render('{{#payload}}{{.}}{{/payload}}', [
            'payload' => [MustacheCallableProbe::class, 'markCalled'],
        ]);

        $this->assertFalse(MustacheCallableProbe::$called);
        $this->assertStringNotContainsString('invoked', $rendered);
    }

    public function testExpressionEvaluatorUsesStrictCallables()
    {
        MustacheCallableProbe::$called = false;

        $evaluator = new MustacheExpressionEvaluator();
        $rendered = $evaluator->render('{{#payload}}{{.}}{{/payload}}', [
            'payload' => [MustacheCallableProbe::class, 'markCalled'],
        ]);

        $this->assertFalse(MustacheCallableProbe::$called);
        $this->assertStringNotContainsString('invoked', $rendered);
    }

    public function testCaseTitleDoesNotInvokeArrayCallablesFromRequestData()
    {
        MustacheCallableProbe::$called = false;

        $processRequest = new ProcessRequest();
        $title = $processRequest->evaluateCaseTitle('Order of {{name}}', [
            'name' => [MustacheCallableProbe::class, 'markCalled'],
        ]);

        $this->assertFalse(MustacheCallableProbe::$called);
        $this->assertStringNotContainsString('invoked', $title);
    }

    public function testDefaultEngineDoesNotRegisterEncodingHelpers()
    {
        $engine = app(\Mustache_Engine::class);
        $rendered = $engine->render('{{#json}}{{name}}{{/json}}', [
            'name' => 'World',
        ]);

        $this->assertSame('', $rendered);
    }

    public function testEncodingHelpersWorkWhenPassedToTheContainer()
    {
        $engine = app(\Mustache_Engine::class, [
            'helpers' => (new MustacheOptions)->helpers,
        ]);
        $rendered = $engine->render('{{#json}}{{name}}{{/json}}', [
            'name' => 'World',
        ]);

        $this->assertSame('"World"', $rendered);
    }
}

class MustacheCallableProbe
{
    public static $called = false;

    public static function markCalled()
    {
        self::$called = true;

        return 'invoked';
    }
}
