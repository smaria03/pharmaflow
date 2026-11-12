#!/bin/bash
# PostToolUse hook: syntax-check every PHP file the agent edits.
# Exit code 2 sends the error back to the agent so it fixes it immediately.
file=$(php -r '$d = json_decode(stream_get_contents(STDIN), true); echo $d["tool_input"]["file_path"] ?? "";')
case "$file" in
  *.php)
    if ! out=$(php -l "$file" 2>&1); then
      echo "PHP syntax error in $file:" >&2
      echo "$out" >&2
      exit 2
    fi
    ;;
esac
exit 0
