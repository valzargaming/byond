# 09 — Verification with Defogger and evidence trail

## 1. Tooling used

- **Sapphire Defogger** (`~/Projects/sapphire/defogger`): native Linux ptrace debugger,
  x86 16/32/64 decoder, Kscript, memory/maps/register inspection, software/hardware
  breakpoints, KTR tracing, remote/KDP/RSP backends.
- **Defogger Workbench** (`~/Projects/sapphire/defogger-wb`): binary inspector whose
  loader supports ELF64/PE32+/Mach-O/raw; it does not parse PE32 (32-bit) directly, so
  it was used for raw/PE-adjacent checks while PE32 metadata and symbol extraction used
  `objdump`/`llvm-readobj`/`llvm-undname` + PE parsing.
- **Wine 11.23** under an isolated prefix (`/tmp/opencode/wp3`/`wp5`, headless with
  `DISPLAY` unset for setup; offscreen Wayland/Xwayland for DreamSeeker capture).

## 2. Installing/unpacking

7-Zip 25.01 extracted the NSIS payload to `/tmp/opencode/byond-nsis` (59 files,
21,386,193 bytes). The bundled binaries were hashed and imported into
`docs/evidence/sha256sums.txt`.

## 3. Live execution (observed)

### Headless DreamDaemon test
A minimal world (`test.dme` → `test.dmb`) was compiled with `wine dm.exe -clean
test.dme` and hosted with:

```sh
wine /.../bin/dd.exe test.dmb 6123 -safe -invisible -console
```

Server output:
```text
Logging in...
BYOND pager is offline. Connecting as Guest.
World opened on network port 6123.
Welcome BYOND! (5.0 Public Version 516.1692)
SPECPROBE world started
```

DreamSeeker was launched in an offscreen Wayland sandbox through a local TCP proxy
(port 6124 → 6123). A Python proxy recorded 60 sequential auto-reconnect sessions
(handshake, 23 server frames per session, 5 client frames per session). All 1,622
session messages decoded with **zero checksum failures** using the recovered cipher.
The representative transcript is in [`evidence/decoded-session.md`](evidence/decoded-session.md).

### Defogger live attach and verification

1. **Target launch.** BYOND's 32-bit PE code runs inside Wine's 64-bit host process.
   Defogger's native `attach` is restricted by Yama `ptrace_scope=1`; for verification
   a test-only `LD_PRELOAD` shim (`/tmp/opencode/allow_ptrace.so`) interposed
   `prctl(PR_SET_PTRACER, ...)` so Wine's client processes allowed inspection. The
   shim is a test harness only; it does not modify BYOND binaries or target behavior.
2. **Module/memory verification.** Defogger attached to the live `dd.exe` server
   process (`pid 3416907`), read `/proc/<pid>/maps`, and confirmed the PE image base
   and bytes in memory:

   ```text
   attached pid 3416907 at 0x...
   x/4bx 0x7a350000  ->  4d 5a 90 00        (MZ header of byondcore.dll)
   maps: 7a350000-7a351000 r--p ... byondcore.dll
         ...loaded .text after header...
   x/16bx 0x7a50be50 ->  55 8b ec 6a ff 68 67 8f 6e 7a 64 a1 ...
   ```

   The runtime address `0x7a50be50` equals `image_base (0x7a350000) + 0x1bbe50`,
   matching `byondcore!server-link message dispatcher` file bytes (`55 8b ec ...`,
   `push ebp; mov ebp,esp; ...`). The image base is ASLR-randomized per launch
   (`0x7afd0000` and `0x7a350000` were both observed), so the base is resolved from
   `/proc/<pid>/maps` each time. This proved Defogger can inspect the loaded PE32
   code/data of the live Wine-hosted server. (Transcript:
   `evidence/defogger-attach-maps.txt`.)
3. **Live breakpoint on the receive path.** On a server launch whose `byondcore.dll`
   base was `0x7afd0000`, a probe client connected to port 6137 and sent the captured
   type-1 handshake frame. A Defogger hardware breakpoint at `0x7b18be50`
   (`image_base + 0x1bbe50`) was hit:

   ```text
   hit hbreak 1 at 0x0000000000000000   (32-bit compat register view; see note)
   ```

   The target's 32-bit compatibility-mode thread exposed registers in the i386
   `user_regs_struct` packing (low dwords contain EIP/ESP and high dwords contain
   CS/SS selectors, e.g. `r11=0x000000237b18be50`), which explains why the generic
   x86-64 register printer displayed zero/garbled field names. The breakpoint hit and
   memory read confirm the server executed the dispatcher on the probe connection.
   Transcript: `evidence/defogger-hbreak.txt`. A subsequent software-breakpoint test
   was discarded after it caused an application fault inside Wine's exception path;
   hardware breakpoints are the safe method for 32-bit compat threads here.

4. **Protocol extraction corroboration.** Static disassembly of the cipher
   (`0x102b8860` encode / `0x102b8800` decode), sequence advance (`0x102a69e0`),
   handshake generator/parser (`0x10039270`, `0x1003b570`), and dispatch tables was
   validated byte-for-byte against the live capture: all handshake keys, key deltas,
   sequence values, padding predicates, and payload checksums matched.

## 4. Reproduction summary

```sh
# unpack installer
7zz x 516.1692_byond.exe -o/tmp/opencode/byond-nsis
# compile a probe world
wine dm.exe -clean test.dme
# run server under Wine
wine dd.exe test.dmb 6123 -safe -invisible -console
# run client in offscreen wayland sandbox with proxy
offscreen -n byond run -- env WINEPREFIX=... wine dreamseeker.exe byond://127.0.0.1:6124
# attach Defogger to the live wine process (with test harness ptracer shim)
defogger -e 'attach <dd_pid>' -e 'maps' -e 'x/16bx <base+rva>' -e 'hbreak <base+rva>' ...
```

## 5. Confidence and limits

| Area | Confidence |
|---|---|
| Module inventory, dependencies, exports | Proven |
| Wire framing, sequence, cipher, handshake, key evolution | Proven by disassembly + 1,622 live messages |
| Observed initial message opcodes/payload bytes | Proven observed |
| Exact semantics of rarely used opcodes | Handler addresses/table proven; meanings inferred/untested |
| Compressed/CRC/gzip message wrappers | Static disassembly proven; not exercised in minimal capture |
| Pager/Hub/vendor HTTP protocol details | Strings + handler code proven; live hub interaction not tested offline |
| Non-exported UI internals | Class/method names proven; behavior inferred from call graphs/strings |
