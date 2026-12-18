# BYOND 516.1692 — extracted architecture specifications

This directory documents the architecture of the BYOND **5.0 Public Version 516.1692**
Windows distribution (`516.1692_byond.exe`, SHA-256
`a852b1a216dec2c48d1a11399dbeeb6ec9613c43159cb34ebb74a5a355caef7b`) as recovered
from its binaries, the bundled BYONDAPI SDK, and live execution of the client and
server under Wine observed with Sapphire's Defogger.

## Document map

| Document | Contents |
|---|---|
| [01-overview-and-artifacts.md](01-overview-and-artifacts.md) | Installer contents, hashes, PE metadata, module roles and dependency graph |
| [02-module-architecture.md](02-module-architecture.md) | `byondcore.dll`, `byondext.dll`, `byondwin.dll`, executable roles, leaked internal class/file map |
| [03-client-architecture.md](03-client-architecture.md) | DreamSeeker, `DungClient`, message/thing/tick/resource pipelines, UI, rendering, audio, skinning |
| [04-server-architecture.md](04-server-architecture.md) | DreamDaemon/`dd.exe`, `DungServer`, security modes, console, world tick, map/resource service, hub reporting |
| [05-network-protocol.md](05-network-protocol.md) | Wire framing, handshake, payload cipher, key evolution, sequence numbers, message codecs, observed opcodes |
| [06-intermediate-and-storage.md](06-intermediate-and-storage.md) | Shared `DungClientServer` layer, threading/events, SocketLib, HTTP/WebResource server, Pager/Hub protocol, SQLite cache, storage |
| [07-dm-compiler-and-runtime-formats.md](07-dm-compiler-and-runtime-formats.md) | DM toolchain, `DungBuilder`, compiler pipeline, `.dmb`/`.rsc`/`.dmi`/savefile formats, map formats |
| [08-byondapi-extension-abi.md](08-byondapi-extension-abi.md) | Public C ABI, `CByondValue`, calling modes, threading/reference-count contract, exports |
| [09-verification-with-defogger.md](09-verification-with-defogger.md) | How Defogger was used, live evidence, reproduction, limitations |
| [10-rendering-audio-and-filters.md](10-rendering-audio-and-filters.md) | Rendering pipeline, appearance composition, map formats, D3D9/GDI backends, HLSL effects, filters, particles, icons, FMODEx audio |
| [11-input-commands-macros-and-ui-skin.md](11-input-commands-macros-and-ui-skin.md) | Mouse procs/params, pointers, keyboard/gamepad macros, `.dms` scripts, built-in commands, `.dmf` skin schema, default skin, winset/winget, browser JS bridge |
| [12-gameplay-runtime-behavior.md](12-gameplay-runtime-behavior.md) | DM value/type model, world tick loop, movement/collision/gliding, view/sight, verbs/stat/Topic flow, savefiles, safety modes, built-in datums, JSON/regex/database |
| [13-protocol-codec-and-handler-semantics.md](13-protocol-codec-and-handler-semantics.md) | Corrected payload reader/writer primitives, handshake parsing/feature flags, typed Cid encoding, decoded field schemas for observed and major message handlers |
| [14-tooling-editors-and-shipped-manuals.md](14-tooling-editors-and-shipped-manuals.md) | Dream Seeker/Dream Maker/Dream Daemon/BYOND pager UI workflows, editors, build/packaging, CHM documentation inventory |
| [15-binary-formats-and-compiler-artifacts.md](15-binary-formats-and-compiler-artifacts.md) | Byte-level DMB header/tail, RSC record layout/kind enum/incremental cache behavior, DMI structure, savefile probe/header/export text, compiler dump formats |
| [16-network-services-webclient-telnet-irc-and-hub-protocols.md](16-network-services-webclient-telnet-irc-and-hub-protocols.md) | HTTP/WebSocket routes/headers, webclient, CGI, telnet/terminal, IRC, hub/pager endpoints and commands |
| [17-dm-language-and-text-semantics.md](17-dm-language-and-text-semantics.md) | Numeric precision, operators/overloading, proc/verb arguments and input types, text literals/tags/CSS/colors/color spaces |

### Appendices and evidence

| Path | Contents |
|---|---|
| [appendices/byondcore.dll.exports.tsv](appendices/byondcore.dll.exports.tsv) | 2,836 exports: RVA, mangled name, demangled MSVC name |
| [appendices/byondext.dll.exports.tsv](appendices/byondext.dll.exports.tsv) | 567 exports (third-party codecs/compression) |
| [appendices/byondwin.dll.exports.tsv](appendices/byondwin.dll.exports.tsv) | 4,254 exports (MFC/UI/graphics classes) |
| `appendices/*.imports.tsv` | Full import table of every shipped PE |
| [appendices/opcode-dispatch.md](appendices/opcode-dispatch.md) | Complete client-receive and server-receive message dispatch tables |
| [appendices/opcode-semantics.md](appendices/opcode-semantics.md) | Annotated active handlers with direct read signatures and callee/string notes |
| [appendices/dm-standard-prelude.txt](appendices/dm-standard-prelude.txt) | Verbatim embedded standard DM prelude (version 516.1692) extracted from `byondcore.dll` |
| [appendices/dm-constants.md](appendices/dm-constants.md) | Complete grouped constant catalog from the prelude |
| [appendices/dm-builtins.md](appendices/dm-builtins.md) | DM built-in names, keywords/operators, defaults and observed runtime limits |
| [appendices/default-skin.md](appendices/default-skin.md) | Default `cfg/byond.dmf` layout and complete skin control/parameter schema |
| [evidence/decoded-session.md](evidence/decoded-session.md) | Fully decoded live DreamSeeker↔DreamDaemon session |
| [evidence/hlsl-effects.txt](evidence/hlsl-effects.txt) | Verbatim embedded D3D9 HLSL effect source from `byondwin.dll` |
| [evidence/binary-format-probes.md](evidence/binary-format-probes.md) | Hex/byte probes of compiled `.dmb`, `.rsc`, generated savefile, and compiler dump formats |
| [evidence/defogger-hbreak.txt](evidence/defogger-hbreak.txt) | Defogger hardware-breakpoint hit on the server client-link dispatcher |
| [evidence/defogger-attach-maps.txt](evidence/defogger-attach-maps.txt) | Defogger attach/caps/maps output from a live `dd.exe` server |
| [evidence/sha256sums.txt](evidence/sha256sums.txt) | Hashes of all shipped binaries |

## Evidence labels

- **Proven** — directly visible in exported symbols, disassembly, PE data, or observed on the wire.
- **Observed** — captured live from the shipped client/server under test.
- **Inferred** — strongly indicated by names, payloads, or call graph, but not individually traced to completion.
- **Unknown** — not established by this pass.

Every claim below is annotated or clearly framed using these categories.
