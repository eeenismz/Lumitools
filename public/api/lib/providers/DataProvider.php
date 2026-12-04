<?php
// Contract every data source must follow. index.php only talks to this interface.
interface DataProvider {
    // The job the game currently shows the character on (e.g. "ironfist").
    public function getCurrentJob(): string;

    // The CharacterSnapshot array for one job (each job's gear is stored separately),
    // or null when there is no data for that job yet.
    public function getSnapshot(string $job): ?array;
}
