<?php

namespace Drupal\portolan_sync\Synchronization;

/**
 * Transfers files between local and remote hosts.
 *
 * @package Drupal\portolan_sync\Synchronization
 */
class RemoteFileTransfer implements FileTransferInterface {

  /**
   * {@inheritDoc}
   *
   * @param string $from
   *   A remote location of the form user@host:/path (globs allowed).
   * @param string $to
   *   A local file path.
   */
  public function copy(string $from, string $to) {
    [$host, $path] = explode(':', $from, 2) + [1 => ''];
    if ($host === '' || $path === '') {
      return FALSE;
    }

    // Remove any previous download so a failed transfer cannot leave a stale
    // file behind that would be re-imported.
    if (file_exists($to)) {
      unlink($to);
    }

    $result = $this->sftp($host, sprintf('get %s %s', $path, $to));
    if ($result === 0 && file_exists($to) && filesize($to) > 0) {
      return $to;
    }
    return FALSE;
  }

  /**
   * Run an sftp batch command against a remote host.
   *
   * Batch mode (-b) aborts with a non-zero exit if the command fails.
   *
   * @param string $host
   *   The remote user@host.
   * @param string $command
   *   The sftp command to run.
   *
   * @return int
   *   The sftp exit code.
   */
  protected function sftp(string $host, string $command) {
    $output = [];
    $result = NULL;
    exec(sprintf(
      'echo %s | sftp -q -b - -o StrictHostKeyChecking=no -i /app/keys/oclc-sftp.key %s 2>&1',
      escapeshellarg($command),
      escapeshellarg($host)
    ), $output, $result);
    return $result;
  }

}
