<?php
require_once __DIR__ . '/DataProvider.php';

// Serves fictional data (character "MockHero") from public/api/mock/<job>.json. Never touches the game.
class MockProvider implements DataProvider {
    public function getCurrentJob(): string {
        return 'ironfist';
    }

    public function getSnapshot(string $job): array {
        // __DIR__ is public/api/lib/providers, so ../../mock is public/api/mock
        $path = __DIR__ . '/../../mock/' . $job . '.json';
        if (!is_file($path)) {
            throw new RuntimeException('mock data missing for job');
        }
        $snapshot = json_decode(file_get_contents($path), true);
        if (!is_array($snapshot)) {
            throw new RuntimeException('mock data is not valid JSON');
        }
        // Stamp the time at request, so the app shows a fresh "Last synced"
        $snapshot['takenAt'] = gmdate('Y-m-d\TH:i:s\Z');
        $snapshot['job'] = $job;
        return $snapshot;
    }
}
