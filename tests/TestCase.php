<?php

declare(strict_types=1);

/**
 * ============================================================================
 * A-CODE SOLUTIONS - ANALIZAMOS, DISEÑAMOS, TRANSFORMAMOS
 * ============================================================================
 * Proyecto:       Plataforma Evaluadora / Aplicadora de Exámenes (SaaS)
 * Archivo:        TestCase.php
 * Ubicación:      tests/TestCase.php
 * Requerimiento:  RNF-TEC-001
 * Autor:          Calvo Sandoval Miguel Alexander
 * Versión:        1.0.0
 * Fecha Creación: 26/10/2026
 * Descripción:    Clase base de todas las pruebas automatizadas de PHPUnit
 *                 del proyecto.
 * ============================================================================
 */

namespace Tests;

use App\Rules\ExactEmailDomain;
use Egulias\EmailValidator\Validation\DNSGetRecordWrapper;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Validation\FakeDnsGetRecordWrapper;
use Illuminate\Validation\Validator;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $app = parent::createApplication();
        $app->instance(DNSGetRecordWrapper::class, new FakeDnsGetRecordWrapper());
        $factory = $app->make('validator');

        $factory->fakeDnsLookups();
        $factory->resolver(static function ($translator, $data, $rules, $messages, $attributes): Validator {
            return new class($translator, $data, $rules, $messages, $attributes) extends Validator
            {
                public function validateEmail($attribute, $value, $parameters): bool
                {
                    // La librería rechaza el sufijo de pruebas .test antes de consultar el DNS simulado.
                    if (is_string($value) && str_ends_with(strtolower($value), '.test')) {
                        $parameters = array_diff($parameters, ['dns', ExactEmailDomain::class]);
                    }

                    return parent::validateEmail($attribute, $value, $parameters);
                }
            };
        });

        return $app;
    }
}
