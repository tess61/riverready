#!/usr/bin/env python3
"""Upload one file to nuwebspace through an interactive SSH login.

The nuwebspace gateway blocks scp/SFTP but allows an interactive shell. This script runs
ssh in a pseudo-terminal, lets YOU type the passwords, and once the shell prompt appears it
sends the file as base64 text into `base64 -d`, checks the SHA-256, unpacks it and logs out.
Nothing is sent before you are logged in; your passwords never pass through this script's logic.

Usage: python3 deploy/upload_via_ssh.py deploy/out/riverready-deploy.tgz
(Testing without the server: RR_TEST_SHELL=1 PS1='w24025571@test:~$ ' runs a local bash instead of ssh.)
"""
import base64, hashlib, os, pty, re, select, sys, termios, time, tty

HOST = 'w24025571@nuwebspace.co.uk'
REMOTE = '~/riverready-deploy.tgz'
PROMPT = re.compile(rb'w24025571@[\w.-]+:[^\r\n]*\$ ?$')  # e.g. "w24025571@e1edb9018300:~$ "

src = sys.argv[1]
data = open(src, 'rb').read()
digest = hashlib.sha256(data).hexdigest()
lines = base64.encodebytes(data).splitlines(keepends=True)  # 76-char lines

pid, fd = pty.fork()
if pid == 0:
    # RR_TEST_SHELL lets the script be tested against a local shell instead of the server.
    cmd = os.environ.get('RR_TEST_SHELL')
    os.execvp(*(['bash', ['bash', '--norc', '-i']] if cmd else ['ssh', ['ssh', HOST]]))

out = b''

def pump(timeout, show):
    """Read whatever ssh printed; optionally echo it to the screen."""
    global out
    r, _, _ = select.select([fd], [], [], timeout)
    if fd in r:
        try:
            chunk = os.read(fd, 65536)
        except OSError:
            sys.exit('\nSSH session ended.')
        out = (out + chunk)[-100000:]
        if show:
            os.write(sys.stdout.fileno(), chunk)

def wait_for(pattern, limit):
    end = time.time() + limit
    while time.time() < end:
        pump(0.2, False)
        m = re.search(pattern, out)
        if m:
            return m
    return None

# Phase 1: interactive login. Your keystrokes go straight to ssh until the shell prompt shows.
print('Log in as usual (type both passwords). The upload starts by itself after login.\n')
interactive = sys.stdin.isatty()
old = termios.tcgetattr(sys.stdin) if interactive else None
if interactive:
    tty.setraw(sys.stdin)
try:
    while not PROMPT.search(out[-300:]):
        r, _, _ = select.select([fd] + ([sys.stdin] if interactive else []), [], [], 0.2)
        if sys.stdin in r:
            os.write(fd, os.read(sys.stdin.fileno(), 1024))
        if fd in r:
            pump(0, True)
finally:
    if interactive:
        termios.tcsetattr(sys.stdin, termios.TCSADRAIN, old)

# Phase 2: send the file. Ctrl-D (\x04) at the start of a line ends base64's input.
print(f'\n\nLogged in. Sending {len(data)} bytes ({len(lines)} lines)...')
os.write(fd, f'stty -echo; base64 -d > {REMOTE}\n'.encode())
time.sleep(1)
for i, line in enumerate(lines, 1):
    os.write(fd, line)
    pump(0, False)                      # keep draining so nothing backs up
    if i % 200 == 0:
        time.sleep(0.05)
        print(f'\r  {i}/{len(lines)} lines', end='', flush=True)
os.write(fd, b'\x04')
time.sleep(1)
out = b''
os.write(fd, f"stty echo; echo SU''M=$(sha256sum {REMOTE} | cut -c1-64)\n".encode())
m = wait_for(rb'SUM=([0-9a-f]{64})', 60)
remote = m.group(1).decode() if m else None
print(f'\n  local  sha256 {digest}\n  remote sha256 {remote}')

if remote != digest:
    os.write(fd, f'rm -f {REMOTE}; exit\n'.encode())
    sys.exit('Checksum MISMATCH: upload was corrupted and has been deleted. Run the script again.')

# Phase 3: unpack into the home folder and show the result.
out = b''
# Quotes split the markers so the echoed command line itself can never match them.
os.write(fd, f"tar -xzf {REMOTE} -C ~ && rm {REMOTE} && echo UNPA''CKED && ls -la ~/riverready ~/riverready-schema.sql ~/riverready/api/.htaccess; echo DO''NE\n".encode())
wait_for(rb'DONE\r?\n', 60)
print(out.decode(errors='replace'))
os.write(fd, b'exit\n')
time.sleep(1)
print('Checksum OK. Upload finished.' if b'UNPACKED' in out else 'Unpack FAILED: see output above.')
