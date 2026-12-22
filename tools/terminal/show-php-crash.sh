#!/usr/bin/env bash
# Print a backtrace for every PHP core dump in a directory. For CI on Ubuntu.
# Prints function names and addresses only: a core dump holds the whole memory
# of the process, so it is neither printed nor uploaded.
set -uo pipefail

directory=${1:?Usage: show-php-crash.sh <directory with core dumps>}
shopt -s nullglob
cores=("$directory"/core.php*)
if [ ${#cores[@]} -eq 0 ]; then
    echo "No PHP core dump in $directory."
    exit 0
fi

command -v gdb >/dev/null || sudo apt-get install -y -qq gdb >/dev/null
binary=$(php -r 'echo PHP_BINARY;')
php -v
php -r 'foreach (["opcache.enable", "opcache.enable_cli", "opcache.jit", "opcache.jit_buffer_size"] as $name) { echo $name, "=", var_export(ini_get($name), true), PHP_EOL; }'
for core in "${cores[@]}"; do
    echo "== $core"
    sudo gdb -batch -nx \
        -ex 'set print frame-arguments none' \
        -ex 'bt 60' -ex 'info registers rip' -ex 'x/6i $pc' -ex 'info proc mappings' \
        "$binary" "$core" 2>&1
done
