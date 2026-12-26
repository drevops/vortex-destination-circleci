<?php

/**
 * @file
 * FTP server for tests: 1 client at a time, no encryption, read only.
 *
 * Usage: php ftp-server.php <address> <directory>
 *
 * Prints each command that it receives. The login is 'user' and 'pass'. Only
 * the first half of a file is sent when a file with the same name and '.cut'
 * at the end exists.
 */

declare(strict_types=1);

/**
 * The command line.
 *
 * @var list<string> $arguments
 */
$arguments = $_SERVER['argv'] ?? [];
[, $address, $root] = $arguments;

$server = stream_socket_server('tcp://' . $address);
$data_server = stream_socket_server('tcp://127.0.0.1:0');

if ($server === FALSE || $data_server === FALSE) {
  exit(1);
}

$data_name = (string) stream_socket_get_name($data_server, FALSE);
$data_port = substr($data_name, (int) strrpos($data_name, ':') + 1);

print 'started' . PHP_EOL;

while ($client = stream_socket_accept($server, -1)) {
  $dir = '';
  $user = '';
  $reply = static fn(string $line): int|false => fwrite($client, $line . "\r\n");

  // The client waits for the end of the data connection.
  $send = static function (string $data) use ($data_server, $reply): void {
    $reply('150 Sending');
    $connection = stream_socket_accept($data_server, 5);

    if ($connection !== FALSE) {
      fwrite($connection, $data);
      fclose($connection);
    }

    $reply('226 Sent');
  };

  $reply('220 Ready');

  while (($line = fgets($client)) !== FALSE) {
    [$command, $argument] = explode(' ', rtrim($line), 2) + [1 => ''];
    print $command . ' ' . $argument . PHP_EOL;
    $path = $root . $dir . '/' . $argument;

    switch ($command) {
      case 'USER':
        $user = $argument;
        $reply('331 Password needed');
        break;

      case 'PASS':
        $reply($user . ':' . $argument === 'user:pass' ? '230 Logged in' : '530 Wrong login');
        break;

      case 'PWD':
        $reply('257 "/"');
        break;

      case 'CWD':
        $is_dir = is_dir($path);
        $dir .= $is_dir ? '/' . $argument : '';
        $reply($is_dir ? '250 Changed' : '550 No such directory');
        break;

      case 'TYPE':
        $reply('200 Set');
        break;

      case 'EPSV':
        $reply('229 Passive (|||' . $data_port . '|)');
        break;

      case 'NLST':
        $send(implode('', array_map(static fn(string $name): string => $name . "\r\n", array_diff(scandir($root . $dir) ?: [], ['.', '..']))));
        break;

      case 'SIZE':
        $reply(is_file($path) ? '213 ' . filesize($path) : '550 No such file');
        break;

      case 'RETR':
        if (!is_file($path)) {
          $reply('550 No such file');
          break;
        }

        $data = (string) file_get_contents($path);
        $send(file_exists($path . '.cut') ? substr($data, 0, intdiv(strlen($data), 2)) : $data);
        break;

      case 'QUIT':
        $reply('221 Bye');
        break 2;

      default:
        $reply('502 Not supported');
    }
  }

  fclose($client);
}
