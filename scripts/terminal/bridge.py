"""Resize the controlling PTY over a separate pipe, never via shell input."""
import fcntl
import os
import pty
import select
import struct
import sys
import termios


def resize(fd, rows, columns):
    fcntl.ioctl(fd, termios.TIOCSWINSZ, struct.pack("HHHH", rows, columns, 0, 0))


def write(fd, data):
    while data:
        data = data[os.write(fd, data):]


pid, master = pty.fork()
if not pid:
    os.close(3)
    resize(0, 30, 120)
    os.execv(sys.argv[1], sys.argv[1:])

pending = b""
try:
    while True:
        ready, _, _ = select.select([0, 3, master], [], [])
        if 3 in ready:
            data = os.read(3, 4096)
            if not data:
                break
            pending += data
            while len(pending) >= 4:
                resize(master, *struct.unpack("!HH", pending[:4]))
                pending = pending[4:]
        if master in ready:
            data = os.read(master, 16384)
            if not data:
                break
            write(1, data)
        if 0 in ready:
            data = os.read(0, 16384)
            if not data:
                break
            write(master, data)
finally:
    os.close(master)
