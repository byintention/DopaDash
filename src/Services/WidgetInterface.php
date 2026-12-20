<?php
namespace App\Services;

interface WidgetInterface {
    /**
     * Returns the unique name/key for the widget.
     * e.g., 'basecamp_todos'
     */
    public function getName(): string;

    /**
     * Returns the human-readable display name for the widget.
     * e.g., 'Server Status' instead of 'serverstatus'
     */
    public function getDisplayName(): string;

    /**
     * Fetches the data for the widget.
     * @return array The data to be JSON-encoded and sent to the frontend.
     */
    public function getData(): array;
}
