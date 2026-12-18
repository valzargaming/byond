# 04 — Server architecture (Dream Daemon)

## 1. Executables and responsibilities

| Binary | Type | Role |
|---|---|---|
| `dreamdaemon.exe` | GUI (MFC) | Standard world host; world/port/security/log/hub controls, status pane, "Send Topic To World" |
| `dd.exe` | console | Terminal DreamDaemon (`Dream Daemon terminal version %d.%d`), interactive console commands, crash backtrace (`dbghelp`) |
| `dm.exe` | console | Compiler driver only (uses `DungBuilder` from `byondcore`) |
| `byondcore.dll` | DLL | `DungServer`, `DungBuilder`, `DungPager`, networking, world runtime |

Both server front-ends call `ByondLib::Init(..., ByondServerType)` and construct a
`DungServer` subclass that implements the `_SIO` virtual callback interface.

## 2. `DungServer` surface (71 exported methods)

### Lifecycle and configuration
`InitServer(world_path, world_dir, argv, port?, ..., flags)`, `CloseServer`,
`ShutdownWorld`, `RebootWorld`, `RebootWorldEvent(int)`, `OpenServerPort(addr,
WorldVisibilityEnum, world_channel)`, `CloseOnShutdown_SIO`, `ServerStarted_SIO`,
`ServerStatus_SIO(uchar)`, `ShowSysDialog_SIO`, `StartupAfterDelay_SIO`.

### World properties
`GetWorldPath`, `GetWorldHub`, `GetWorldChannel`, `GetWorldVisibility`,
`GetServerPort`, `GetRemoteServerPort` (client side), `GetHostingFlags`/`SetHostingFlags`,
`GetServerSafetyLevel`/`SetServerSafetyLevel` (`ServerSafetyLevel`),
`GetReachability`/`SetReachability`/`SetReachabilityKnown`,
`GetSleepTicks`, `GetServerMemUsage`, `GetDebugFlag`, `SetTickerSpeed(float)`.

### Players / moderation / hub
`GetBanInfo`/`SetBanInfo`, `GetNextBan`, `GetFriendsInUse`/`SetFriendsInUse`,
`GetFriendsInfo`/`SetFriendsInfo`, `GetNextFriends`, `GetFriendsInUse`,
`ClientGetPassport`, `ClientHubInfoExchange(...)`, `ClientMedalAction(...)`,
`ClientSetHostingVisibility(WorldVisibilityEnum)`, `AllowGuestLogin_SIO`,
`ConnectToByondPager`, `FindHubUpdate`, `RequestStatus`, `SendMessageFromHost`,
`SendWorldTopicMsg`, `RequestNetworkProfile`, `NetworkProfileResults_SIO`,
`RequestServerProfile`, `ServerRecordProc`, `ServerPrefs`,
`ServerUIAction`/`UIAction_SIO`, `DD_PrintToLog`, `DD_SetLogFile`,
`PrintNetworkDiagnostics`, `PrintProcDiagnostics`, `PutCgiFile`,
`SetSendMapsThreadCount(int)`, `GetSteamCommandLine(DMString&)`.

## 3. Command-line options (proven from `dd.exe` strings)

```text
Usage: dd.exe <world.dmb> [port] [options]
  -console          interactive console
  -cd path          working directory (default: world file directory)
  -cgi              run in CGI mode
  -home path        top safe directory
  -invisible        do not announce the world on the BYOND hub
  -log logfile      redirect stderr to logfile
  -logself          send stderr to world.log
  -map-threads N    number of map-sending threads (<=1 disables threading)
  -once             shut down after all users log out
  -params data      form-url-encoded parameter string
  -ports range      range of ports that may be used
  -profile          start with profiler enabled
  -quiet            less noise in logfile
  -safe             file access restricted to world directory
  -trace            output debug trace-log (trace.txt)
  -trusted          full file and shell access
  -ultrasafe        no file access
  dd.exe -version   print BYOND version and exit
```

`dreamdaemon.exe` exposes matching settings (`world-dir`, `daemon-file`, `host-port`,
`host-visibility`, `host-security`, `trusted.txt`, `guest-login`, log-state/log-file,
`window-pos`, `window-on-top`, `minimize`).

## 4. Security model (proven from `dreamdaemon.exe`/`dd.exe`/`byondcore.dll`)

Three levels, controlled by `ServerSafetyLevel`:

- **ultrasafe** — no file access; also blocks external `call_ext`/`load_ext` and shell.
- **safe** — file access limited to the world directory and subdirectories. Default when
  the world file name matches its parent directory ("safe directory").
- **trusted** — full filesystem/shell access. External DLL use requires trusted mode or
  entries in `trusted.txt`; server prints a security warning listing the required path.

Safety violations log messages such as:
`Safety violation: tried to access '%s' outside of current directory.`,
`Safety violation: tried to use external call_ext() or load_ext()`,
`Safety violation: tried to use shell()`.
Savefiles also enforce locked-path/location constraints and auto-recovery/export logic.

## 5. Console commands (`dd.exe`)

```text
help / ?        Print help
quit / q        Shutdown server
reboot / r      Reboot server
memory / m      Print memory report
port [num]      Change port (0 to close)
invisible       World visibility => invisible
public          World visibility => public
private         World visibility => private
map-threads N   Number (1 or fewer disables map-send threads)
```

Additional built-in server commands exist through the in-world prompt (`?`, `.`, `@`
command prefixes, `begin an account command`, `debugging commands`, `-once`, `-quiet`).

## 6. Server network accept path

The world TCP listener is opened by `DungServer::OpenServerPort` (via `SocketLib`).
The accept/read path is in `net/srvsock.cpp` + `server/slink.cpp` and supports several
protocols on the **same port** (protocol guessing; strings `Unknown protocol in
OpenClientLink(%s)`, `Connection failed: unknown protocol.`, `refused protocol`):

1. **Flash cross-domain policy request** — literal `<policy-file-request/>` gets
   `<cross-domain-policy>...` response.
2. **HTTP** — starts with `GET `, supports HTTP/1.1 headers/status, `Range`,
   `Content-Encoding: gzip`, `Host`, `Origin`, `Sec-WebSocket-Key`, WebSocket upgrade
   (`HTTP/1.1 101 Switching Protocols`), static file serving, CGI (`-cgi`, `CGI` link).
3. **TELNET** — line-based telnet negotiation (`Telnet command/option`, CR/LF handling,
   `IAC` bytes `0xFF`), default `telnet.dms` script.
4. **BYOND binary protocol** — the game protocol documented in `05-network-protocol.md`.
5. **Server-to-server / world links** — special message wrappers (`SRV2SRV_MSG`,
   `Double response in SRV2SRV_MSG`, `Received PING from remote server`,
   `ServerToServer received unexpected msg %hu`) and remote world connection tests
   (`ServerWorldConnectionTest`, `CheckPassport`, `ServerToServerSocket`).

### Connection/server phase state machine (proven by disassembly)

The server keeps a phase in each client record (`client+0x54`):

- **Phase 0** (`server` dispatch `0x101e0200`): accepts only handshake/setup messages
  `0x2e` (IP/port helper via `0x101b6a70`), `0x83` (client setup),
  `0x100` (other setup); other types go to cleanup/queue helper.
- **Phase 1**: accepts `0x1a` (client join/load, handler `0x101d4820`); other messages
  invoke cleanup/default (`0x101ca900`).
- **Phase 2**: main world link; dispatches through `0x101da1f0` (jump table
  `0x101db490`, byte table `0x101db548`) with handlers for ~40 opcodes and
  `Unexpected message %hu,%u` for the rest.

### Server message sender

`slink.cpp` constructs `Msg` objects with the shared writer helpers, passes them to
`ClientSocket` (per-connected-client queue), where:
- sequence numbers are prefixed for client-bound framing where applicable (see protocol doc);
- payloads are encrypted/checksummed with the session key;
- optional compression (`zStream` gzip; strings `Unexpected compression mixture`,
  `Compressed data`, `Failed to set transport length on compressed data`);
- resource/file transfers use page/chunk framing (`0x7fe00` = 524,288-byte page size,
  `packet_num`, `max`, `pid`, `crc`, `download list`, cache lookup by CRC, `fseek`
  retries, `fwrite`, `Missing download data`).

## 7. World loop and server tick

- `server/Stick.cpp` and `TimeLib` manage world ticks and lag (`tick_lag`, `tick_usage`,
  `GetSleepTicks`, `SetTickerSpeed`, backlog ticks).
- The ticker is also affected by client messages observed at join: server sends
  `0x37` with two `u32 100 100` and `0x3b`/`0x3c...` world timing/config fields.
- Map delivery can use a thread pool (`-map-threads`, `SetSendMapsThreadCount`,
  `Outputting debug trace-log...`, `Map sending will now use %d threads`).
- Server `DungThreadManager`/`DungThreadPool` schedule async work (network I/O, hub
  requests, map sends, downloads).

## 8. World runtime features exposed through `DungServer`/`byondcore`

- **Hub reporting** (`hub.byond.com`): visibility public/private/invisible, port
  reachability via BYOND hub, world topic/status, hub update checks, `FindHubUpdate`.
- **Pager integration**: `ConnectToByondPager`, guest login, pass/keys, banned/friends
  lists, host visibility.
- **CGI/HTTP**: `-cgi` mode, `PutCgiFile`, `byondcert`/`cookies` handling, malformed
  request diagnostics.
- **Savefiles / files**: `Sfile.cpp` enforces safe paths, savefile versioning, automatic
  recovery/export, CRC cache, resource conflict detection.
- **Profiling**: `-profile`, `RequestServerProfile`, `ServerRecordProc`,
  `NetworkProfileResults_SIO`.
- **Steam**: `GetSteamCommandLine`, Steam auth ticket callbacks (`SteamData`).

## 9. Observed server behavior on a minimal world (live)

Compiled `test.dme` produced `test.dmb` (`world bin v516\nmin compatibility v514 468\n`).
`dd.exe test.dmb 6123 -safe -invisible -console` wrote:

```text
BYOND pager is offline. Connecting as Guest.
World opened on network port 6123.
Welcome BYOND! (5.0 Public Version 516.1692)
```

It accepted `DreamSeeker` connections, negotiated version 516 vs minimum 490 / 276,
and streamed the fixed bootstrap message set documented in
`docs/evidence/decoded-session.md` (all 60 captured sessions produced the same sequence
of 23 server messages with only handshake padding/delta and timing/counter values
changing).
