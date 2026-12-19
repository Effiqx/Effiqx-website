<?php
/**
 * Optional: copies every saved change into the site's GitHub repository as one commit,
 * so the next deploy (or a rebuild) keeps the edits instead of overwriting them.
 *
 * Needs a fine-grained personal access token limited to the one repository with
 * "Contents: Read and write". The token is kept in the private data folder only.
 *
 * Files that fail to sync are queued in pending-sync.json and retried on the next save
 * or from the "Retry" button.
 */
final class GitHubSync
{
    private $cfg;
    private $dataDir;

    public function __construct(array $cfg, string $dataDir)
    {
        $this->cfg = $cfg;
        $this->dataDir = $dataDir;
    }

    public function enabled(): bool
    {
        $c = $this->cfg;
        return !empty($c['enabled']) && $c['owner'] !== '' && $c['repo'] !== '' && $c['token'] !== '';
    }

    public function pending(): array
    {
        $f = $this->dataDir . '/pending-sync.json';
        $d = is_file($f) ? json_decode((string)file_get_contents($f), true) : [];
        return is_array($d) ? $d : [];
    }

    private function setPending(array $p): void
    {
        file_put_contents($this->dataDir . '/pending-sync.json', json_encode(array_values(array_unique($p)), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Commit files. $files maps a site-relative path ("about/index.html") to its absolute path on disk.
     * The edits log is always included. Returns ['ok'=>bool, 'message'=>string].
     */
    public function push(array $files, string $message, string $siteRoot, string $editsJson): array
    {
        if (!$this->enabled()) return ['ok' => true, 'message' => 'GitHub sync is off.', 'skipped' => true];
        foreach ($this->pending() as $rel) {
            if (!isset($files[$rel]) && is_file($siteRoot . '/' . $rel)) $files[$rel] = $siteRoot . '/' . $rel;
        }
        try {
            $this->commit($files, $message, $editsJson);
            $this->setPending([]);
            return ['ok' => true, 'message' => 'Saved to GitHub.'];
        } catch (Throwable $e) {
            $this->setPending(array_merge($this->pending(), array_keys($files)));
            return ['ok' => false, 'message' => 'Saved on the website, but not yet copied to GitHub: ' . $e->getMessage()];
        }
    }

    private function repoPath(string $rel): string
    {
        $base = trim($this->cfg['site_path'], '/');
        return ($base === '' ? '' : $base . '/') . $rel;
    }

    private function commit(array $files, string $message, string $editsJson): void
    {
        $o = rawurlencode($this->cfg['owner']);
        $r = rawurlencode($this->cfg['repo']);
        $b = $this->cfg['branch'] ?: 'main';
        $tree = [];
        foreach ($files as $rel => $abs) {
            $blob = $this->api('POST', "/repos/$o/$r/git/blobs", ['content' => base64_encode((string)file_get_contents($abs)), 'encoding' => 'base64']);
            $tree[] = ['path' => $this->repoPath($rel), 'mode' => '100644', 'type' => 'blob', 'sha' => $blob['sha']];
        }
        if (trim($this->cfg['edits_path']) !== '') {
            $blob = $this->api('POST', "/repos/$o/$r/git/blobs", ['content' => base64_encode($editsJson), 'encoding' => 'base64']);
            $tree[] = ['path' => trim($this->cfg['edits_path'], '/'), 'mode' => '100644', 'type' => 'blob', 'sha' => $blob['sha']];
        }
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $ref = $this->api('GET', "/repos/$o/$r/git/ref/heads/" . rawurlencode($b));
            $head = $ref['object']['sha'];
            $commit = $this->api('GET', "/repos/$o/$r/git/commits/$head");
            $newTree = $this->api('POST', "/repos/$o/$r/git/trees", ['base_tree' => $commit['tree']['sha'], 'tree' => $tree]);
            if ($newTree['sha'] === $commit['tree']['sha']) return; // nothing changed
            $new = $this->api('POST', "/repos/$o/$r/git/commits", ['message' => $message, 'tree' => $newTree['sha'], 'parents' => [$head]]);
            try {
                $this->api('PATCH', "/repos/$o/$r/git/refs/heads/" . rawurlencode($b), ['sha' => $new['sha'], 'force' => false]);
                return;
            } catch (RuntimeException $e) {
                if ($e->getCode() !== 422) throw $e; // 422 = someone pushed meanwhile: retry on the new head
            }
        }
        throw new RuntimeException('the repository kept changing while saving. Try again.');
    }

    /** Checks the token can see and write the repository. */
    public function test(): string
    {
        $o = rawurlencode($this->cfg['owner']);
        $r = rawurlencode($this->cfg['repo']);
        $repo = $this->api('GET', "/repos/$o/$r");
        if (empty($repo['permissions']['push'])) return 'The token can read ' . $repo['full_name'] . ' but cannot write to it. Give it "Contents: Read and write".';
        $this->api('GET', "/repos/$o/$r/git/ref/heads/" . rawurlencode($this->cfg['branch'] ?: 'main'));
        return 'Connected to ' . $repo['full_name'] . ' (branch ' . ($this->cfg['branch'] ?: 'main') . ').';
    }

    private function api(string $method, string $path, ?array $body = null): array
    {
        if (!function_exists('curl_init')) throw new RuntimeException('this server has no PHP curl extension.');
        $ch = curl_init('https://api.github.com' . $path);
        $headers = ['Accept: application/vnd.github+json', 'Authorization: Bearer ' . $this->cfg['token'],
                    'X-GitHub-Api-Version: 2022-11-28', 'User-Agent: site-editor'];
        if ($body !== null) $headers[] = 'Content-Type: application/json';
        curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $headers,
                                CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 10]);
        if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        $res = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($res === false) throw new RuntimeException('could not reach GitHub (' . $err . ').');
        $data = json_decode($res, true) ?: [];
        if ($code >= 300) {
            $msg = $data['message'] ?? ('HTTP ' . $code);
            if ($code === 401) $msg = 'GitHub rejected the token (it may have expired).';
            if ($code === 404) $msg = 'repository or branch not found, or the token cannot see it.';
            throw new RuntimeException($msg, $code);
        }
        return $data;
    }
}
