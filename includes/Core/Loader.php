<?php
/**
 * Gestor centralizado de hooks (actions y filters) de PodcastWP.
 *
 * @package PodcastWP\Core
 */

declare(strict_types=1);

namespace PodcastWP\Core;

defined('ABSPATH') || exit;

/**
 * Registra y ejecuta acciones y filtros de WordPress de forma desacoplada.
 */
final class Loader
{
    /**
     * Acciones registradas.
     *
     * @var array<int, array{hook: string, callback: callable|array{0: object|string, 1: string}, priority: int, accepted_args: int}>
     */
    private array $actions = [];

    /**
     * Filtros registrados.
     *
     * @var array<int, array{hook: string, callback: callable|array{0: object|string, 1: string}, priority: int, accepted_args: int}>
     */
    private array $filters = [];

    /**
     * Agrega una nueva acción de WordPress.
     *
     * @param string          $hook          Nombre del hook.
     * @param object|callable $component     Instancia de clase o callable directo.
     * @param string|null     $method        Nombre del método si $component es un objeto.
     * @param int             $priority      Prioridad de ejecución.
     * @param int             $accepted_args Número de argumentos aceptados.
     */
    public function addAction(
        string $hook,
        object|callable $component,
        ?string $method = null,
        int $priority = 10,
        int $accepted_args = 1
    ): void {
        $this->actions[] = [
            'hook'          => $hook,
            'callback'      => $this->normalizeCallback($component, $method),
            'priority'      => $priority,
            'accepted_args' => $accepted_args,
        ];
    }

    /**
     * Agrega un nuevo filtro de WordPress.
     *
     * @param string          $hook          Nombre del hook.
     * @param object|callable $component     Instancia de clase o callable directo.
     * @param string|null     $method        Nombre del método si $component es un objeto.
     * @param int             $priority      Prioridad de ejecución.
     * @param int             $accepted_args Número de argumentos aceptados.
     */
    public function addFilter(
        string $hook,
        object|callable $component,
        ?string $method = null,
        int $priority = 10,
        int $accepted_args = 1
    ): void {
        $this->filters[] = [
            'hook'          => $hook,
            'callback'      => $this->normalizeCallback($component, $method),
            'priority'      => $priority,
            'accepted_args' => $accepted_args,
        ];
    }

    /**
     * Registra todas las acciones y filtros acumulados en WordPress.
     */
    public function run(): void
    {
        foreach ($this->filters as $hook) {
            add_filter(
                $hook['hook'],
                $hook['callback'],
                $hook['priority'],
                $hook['accepted_args']
            );
        }

        foreach ($this->actions as $hook) {
            add_action(
                $hook['hook'],
                $hook['callback'],
                $hook['priority'],
                $hook['accepted_args']
            );
        }
    }

    /**
     * Normaliza el callback para add_action / add_filter.
     *
     * @param object|callable $component Instancia de clase o callable.
     * @param string|null     $method    Nombre del método si aplica.
     * @return callable|array{0: object|string, 1: string}
     */
    private function normalizeCallback(object|callable $component, ?string $method): callable|array
    {
        if (is_callable($component) && $method === null) {
            return $component;
        }

        return [$component, (string) $method];
    }
}
