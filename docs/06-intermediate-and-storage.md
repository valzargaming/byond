# 06 — Intermediate architecture and storage

This layer sits between the game client/server and the Windows/UI front-ends: the
shared `DungClientServer` interface, threading/socket services, HTTP server, Pager/Hub
protocol, SQLite cache, and configuration/cache files.

## 1. `DungClientServer` — the dual client/server interface

`DungClientServer` (14 exported methods) is the **intermediate bridge** used when a
Dream Seeker process hosts a world locally (single-player / "Start a server" UI):

- It has **two vtable subobjects**, proven by the exported symbols:
  - `DungClientServer::'vftable'{for 'DungClient'}`
  - `DungClientServer::'vftable'{for 'DungServer'}`
  This is a multiple-inheritance or dual-interface class implementing both the client
  and server callback contracts in one process.
- Its virtuals override:
  `AllowGuestLogin_SIO`, `ClientGetPassport`, `ClientHubInfoExchange`,
  `ClientMedalAction`, `ClientSetHostingVisibility`, `UIAction_SIO`, and client-side
  counterparts.
- `DungClient::StartupServer(path, port)` starts an embedded local server from the
  client process; `DungServer` is instantiated/invoked by the UI front-end with `_SIO`
  (server interface output) callbacks, while `DungClient` uses `_CIO` (client interface
  output) callbacks, and `DungPager` uses `_PIO` (pager interface output) callbacks.
- `DungClientServer` therefore forwards shared UI actions/profile/passport/hub requests
  between the local server and local client UI without going through Winsock for every
  event.

### Callback naming convention (proven from virtual export names)
- `_CIO` — Client Interface Output (client UI callbacks: render, skin, splash, pager
  text, sound query, profile results, connection events, auto-reconnect).
- `_SIO` — Server Interface Output (server host UI: port/status/log, reboot, shutdown,
  UIAction, world visibility, profile results, sys dialogs, network diagnostics).
- `_PIO` — Pager Interface Output (pager/hub UI: hub info updates, install progress,
  pager alerts, leave session, pager actions).

## 2. Shared message codec and transport classes

### `ClientSocket` / server socket (`net/clisock.cpp`, `net/srvsock.cpp`, `net/Wsocklib.cpp`)
- `ClientSocket` is the per-connection state machine object (0x560 bytes at client
  side; per-server-client link at server side):
  - fields include socket handle (`+0x8`), cipher key (`+0x10`), expected sequence
    (`+0x14`), protocol state (`+0x16`), connection phase (`+0x6`), handshake flags,
    buffer/offset fields (`+0xf0`, `+0xf4`, `+0xf8`, `+0x100`, `+0x108`), statistics
    counters (`+0x98..+0xc4`), queue head/tail (`+0x548/+0x50`), download/file state
    (`+0x530`, `+0x534`, `+0x538`, `+0x53c`), and world/pager pointers.
  - send path (`0x102a8d40`): encrypts payload with key, writes header, optionally
    prepends sequence, enqueues/sends through `SocketLib::WriteSocket`.
  - recv state machine (`0x102a7030`): protocol detection (HTTP/`<`/telnet/binary),
    reads sequence/header/body, decrypts payload via `0x102b8800`, dispatches to
    virtual handler (`vtable+0xc`), handles compressed wrappers, queue/file transfer,
    keepalive/stat counters.
- `SocketLib` (`Wsocklib.cpp`, 39 exports) wraps Winsock:
  - `Init(callback, HWND, msg, ...)`, `OpenClientSocket`, `OpenServerSocket(address,
    port_out)`, `AcceptClientSocket`, `BindLocal`, `OpenLoopbackSocket`,
    `ProcessLoopbacks`, `ReadSocket`, `WriteSocket`, `CloseSocket`, `KillSocket`,
    `CancelSocketIO`, `WaitForSocketIO`, `SetSocketBlocking`, `SetSocketBuffering`,
    `SocketSendEOF`, `RegisterSocketCallback`/`Unregister...`, `Event_io`,
    `Event_nslookup`, `GetSocketAddress`, `GetSocketIPAddress`, `GetMyIPAddress`,
    `ReturnMyIPAddress`, `CancelNSLookup`, `ReportStatus`, `LogPrintf`.
  - `SocketLib` uses Windows messages (`WM_USER`-based) and callbacks for async I/O;
    `ProcessLoopbacks` services internal loopback sockets (used for local client/server
    or browser/resource links without real network).
  - DNS lookup is asynchronous (`GetSocketAddress` callback).

### Message builders and codecs
- Shared little-endian writer/reader helpers (see `05-network-protocol.md §6`).
- `zStream` gzip wrapper:
  - compressor init calls zlib `deflateInit2_` with windowBits `-15`, level/base params,
    writes gzip header (magic `0x1f 0x8b`, flags, timestamp/extra/name/comment,
    CRC16), raw deflate blocks, CRC32 + length trailer, checksum validation;
  - decompressor validates magic/header/CRC and emits `Invalid gzip header`,
    `zStream decompression failure`, `Compression checksum does not match`.
- Byte buffer (`Msg`/`StringEditor`): segmented/chunked allocation (allocation header
  stores chunk-size metadata, grows by `len + 0x200` guard), with HTML/URL/XML/JSON/
  DM escaping helpers exported as `StringEditor::Add*`.

## 3. Threading, events, timers, callbacks

Exported primitives:
- `DungThreadManager`: `Init`, `AddTask`, `ProcessCallbacks`, `Call(...)` overloads
  (marquee/queued function invocation with typed arguments), `IsCurrent`, `WaitAny`.
- `DungThread`: `DungThread(fn, data, event)`, `Sleep(ms)`, `Wait(ms)`.
- `DungThreadShared` / `DungThreadEventShared` / `DungThreadEvent`: reference-counted
  wait/event objects with `Set`/`Reset`/`Pulse`/`Wait`/`IncRef`/`DecRef`.
- `DungThreadPool`: thread pool with `Add(task_fn, data)`, `WaitAll`.
- `DungThreadTask`: task list with `DeleteAll`.
- `TimeLib`: `Init(HWND, interval, callback)`, `Event_io`, `RestartTimer`, `AddTimer`,
  `Ticks`, `BacklogTicks`, `ThreadHasTimers`, `TimeMinusAsTicks`, tick/backlog
  accounting (uses `QueryPerformanceCounter`/`timeSetEvent`/`timeBeginPeriod`).
- `ClassyCallback`: small closure object `{vtable, callback_fn, data}` used throughout
  for async HTTP/hub/file callbacks and UI `PostMessage` plumbing.
- `DungLocker`/`DungMutex`: lightweight locks around shared state.
- **Shared memory helpers**: `AllocShared`, `CopyShared`, `CloneShared`,
  `ReallocShared_Safe`, `AssignStatic`, used to pass data across threads/UI without
  Windows shared-memory handles.

## 4. Embedded HTTP server (`byondcore` `ByondHttp*`)

Used for:
- local WebResource server (`Webrsc.cpp`) serving `html/`, `.html`, `.css`, `.js`,
  skin/assets to the in-game browser (`http://127.0.0.1:<port>`),
- CGI/world HTTP endpoints (`DungServer::PutCgiFile`),
- hub/pager download plumbing and update checks.

Classes:
- `ByondHttpServer`: `Open(port, bind_addr?)`, `AcceptLinks`, `AddLink`, `RemoveLink`,
  `Close`, virtual `HandleRequest(ByondHttpRequest*)`.
- `ByondHttpServerLink`: per-connection parser/writer: `RegisterCallbacks`,
  `NextRequest`, `ParseLine`, `ReadMsg`, `WriteBuffer`, `SendBuf`, `Shutdown`,
  `ShutdownNow`, `Detach`, refcounts. HTTP/1.1 keep-alive, `Content-Length`,
  `Connection: close`, `Connection: Upgrade`, `HTTP/1.1 101 Switching Protocols`.
- `ByondHttpHeader`: case-insensitive/typed header dictionary (`name, value`).
- `ByondHttpRequest`: builder/reply helper: `AddHeader`, `RemoveHeader`,
  `FindHeader`, `HeaderValue`, `BuildFile`, `BuildText`, `Redirect(status, headers)`,
  `Reply(status, source_request)`, `Complete`, refcounted.
- HTTP client: WinHTTP imports (`WinHttpOpen`, `WinHttpConnect`,
  `WinHttpOpenRequest`, `WinHttpSendRequest`, `WinHttpReceiveResponse`,
  `WinHttpReadData`, `WinHttpQueryDataAvailable`, `WinHttpAddRequestHeaders`,
  `WinHttpCrackUrl`, status callbacks) for hub/web downloads.

## 5. Pager / Hub link (`DungPager`, `net/dtclink.cpp`)

`DungPager` (66 exports) owns the BYOND Hub/Pager connection:
- connection/login: `Init`, `Connect(host, bool, channel?)`, `Login`, `RovingLogin`,
  `WebIdLogin`, `Logout`, `DownloadKey`, `DeleteKey`, `GetConnectionContents`,
  `SetConnectTimeout`, `Unreachable`, `PublishProxyPort`, `BeginShutdown`,
  `LeavePagerSessionOpen_PIO`.
- social/status: `AddFriend`/`DelFriend`, `AddFoe`/`DelFoe`, `AddGame`/`DelGame`,
  `AddWaitingList`/`DelWaitingList`, `GetFriendInfo`, `GetPagerContents`,
  `GetPagerStatus`, `GetPagerPolicy`, `GetHubNews`, `RefreshOnlineStatus`,
  `Event_HubLookup`.
- hub search/detail: `RequestHubSearchInfo(...)`, `RequestHubDetailInfo(...)`,
  `RequestHubSearchInfoLiveUpdate`, `GetLiveGames`, `HubInfoUpdated_PIO`.
- downloads/install/update: `Install`, `Uninstall`, `UpgradeBYONDFromURL`,
  `GetInstallationContents`, `InstallProgress_PIO`, `CancelFileTransfer`,
  `GetAdStatus`.
- actions: `PagerAction`, `PagerAlert_PIO`, `PutAlert_PIO`, `SendPages`,
  `SetPagerStatus`, `UIAction`, `ShowSysDialog`.

The link implementation (`dtclink.cpp`) contains:
- message switch logging `Pager msg type=%hu,length=%u` and `hub msg type=%hu, length=%u`;
- hub database/local cache query building (SQL strings);
- hub download/install zip handling (`InstallHubZipFile`, `zipcrc`, `ziplen`,
  `mtime`, `rtime`, `byondsys`, `file://%s`);
- hub command parser with prefixes:
  `clear:`, `clear worlds:`, `clear guild: `, `guild: `, `friend: `, `cofriend: `,
  `unfriend: `, `foe: `, `unfoe: `, `lookup: `, `offline: `, `id: `, `online: `,
  `at: `, `world: `, `status: `, `desc: `, `world id: `, `byond member: `,
  `world host: `, `game: `, `game id: `, `game name: `, `watchers: `, `waiters: `,
  `download: `, `play: `, `waiting: `, `ungame: `, `world offline: `,
  `world online: `, `players: `, `host: `, `world_flags: `, `delfile: `,
  `hubfile: `, `title: `, `url: `;
- status/error strings: `BYOND Hub: Access denied!`, `BYOND Hub: connection failed.`,
  `BYOND hub cannot be accessed at this time.`, `Invalid hub info: %s`,
  `Removed '...' from the list of users banned from logging in to games you host.`,
  `reason=pager+ban`, media quality levels `low/medium-low/medium/medium-high/high`,
  `pager-unreachable`.
- Login/password key encryption: `PwordCrypt` levels enum (`PwordCryptLevel`) and
  `GenKeyLoginCommand`/`GenRovingKeyLoginCommand`; roving keys (key domain not stored
  locally), `KeyPasswordEncryptionLevel`.

### Hub HTTP endpoints observed in strings
`hub.byond.com`, `http://www.byond.com/`, `http://www.byond.com/games/`,
`http://www.byond.com/HubPorts`, `https://secure.byond.com/login.cgi/`,
`https://secure.byond.com/members/`, `http://www.byond.com/members/`,
`/byond.js`, `byond.dms`, `defaultSkin.dms`, `irc.dms`, `telnet.dms`.

## 6. Local hub cache — embedded SQLite (`LocalDB`)

`byondcore` statically links SQLite and exposes a `LocalDB` class (`localhub.db`).
Exact schema statements from the binary:

```sql
CREATE TABLE IF NOT EXISTS hub (
  id UNSIGNED INTEGER PRIMARY KEY,
  path VARCHAR(111), cpath VARCHAR(111), name VARCHAR(80),
  author VARCHAR(30), cauthor VARCHAR(30),
  description VARCHAR(255), long_description TEXT,
  zip_len UNSIGNED INTEGER NOT NULL DEFAULT 0,
  hubtype VARCHAR(10), date DATETIME, playtime DATETIME, rtime DATETIME,
  flags UNSIGNED INTEGER NOT NULL DEFAULT 0,
  local_flags UNSIGNED INTEGER NOT NULL DEFAULT 0,
  icon VARCHAR(20), small_icon VARCHAR(20), banner VARCHAR(20), list VARCHAR(20),
  tags VARCHAR(255), fans UNSIGNED INTEGER, score REAL,
  version INTEGER, latest_version INTEGER, has_benefits INTEGER, benefits TEXT
);
CREATE INDEX hub_author ON hub (cauthor);
CREATE INDEX hub_date ON hub (date);
CREATE INDEX hub_path ON hub (cpath);
CREATE INDEX hub_fans ON hub (fans);
CREATE INDEX hub_score ON hub (score);
CREATE INDEX hub_rtime ON hub (rtime);
CREATE VIRTUAL TABLE IF NOT EXISTS hub_text USING fts4 (name, description, tags);
CREATE TABLE IF NOT EXISTS user (
  ckey VARCHAR(30) PRIMARY KEY, key_name, gender VARCHAR(10),
  friend_flags UNSIGNED INTEGER, member TINYINT, icon VARCHAR(20),
  open_date DATETIME, description TEXT, home_page TEXT, rtime DATETIME
);
CREATE TABLE IF NOT EXISTS live (
  hub UNSIGNED INTEGER, world_name TEXT, worlds UNSIGNED INTEGER,
  players UNSIGNED INTEGER, rtime DATETIME, PRIMARY KEY (hub, world_name)
);
CREATE INDEX live_popular ON live (players, worlds);
CREATE TABLE IF NOT EXISTS server (
  world_id UNSIGNED INTEGER, hub UNSIGNED INTEGER, world_name TEXT,
  world_url_id UNSIGNED INTEGER, status TEXT, host VARCHAR(30),
  players UNSIGNED INTEGER, guests UNSIGNED INTEGER, keys TEXT,
  rtime DATETIME,
  PRIMARY KEY (world_id, world_url_id, hub, world_name)
);
CREATE INDEX server_hub ON server (hub, world_name);
CREATE INDEX server_url ON server (world_url_id);
CREATE TABLE IF NOT EXISTS hub_pic (
  hub UNSIGNED INTEGER, pic UNSIGNED INTEGER, url VARCHAR(30),
  thumb VARCHAR(30), width UNSIGNED INTEGER, height UNSIGNED INTEGER,
  PRIMARY KEY (hub, pic)
);
CREATE TABLE IF NOT EXISTS medal (
  hub UNSIGNED INTEGER, name VARCHAR(50), icon VARCHAR(20),
  description VARCHAR(255), flags UNSIGNED INTEGER NOT NULL DEFAULT 0,
  position UNSIGNED INTEGER NOT NULL DEFAULT 0, PRIMARY KEY (hub, name)
);
CREATE TABLE IF NOT EXISTS user_medal (
  ckey VARCHAR(30), hub UNSIGNED INTEGER, name VARCHAR(50), date DATETIME,
  PRIMARY KEY (hub, ckey, name)
);
```

Search queries filter `hub.hubtype` in `('', 'game', 'host')`, `live` joins, FTS4
matches on `hub_text(name|tags|description)`, sort clauses `ORDER BY players DESC,
worlds DESC LIMIT ...`, etc. Local flags are manipulated SQL-side
(`UPDATE hub SET local_flags = local_flags & ~...`).

## 7. Cache, config and security files (strings)

| File/item | Purpose |
|---|---|
| `localhub.db` | SQLite hub cache (above) |
| `http_cache.rsc`, `.dyn.rsc`, `.flash.rsc`, `byond.rsc`, `buggy.rsc` | Resource/cache/world resource data; corrupt resource copies go to `buggy.rsc` |
| `trace.txt` | debug trace-log (`-trace`) |
| `cfg/byond.dmf`, `defaultSkin.dms`, `skin.dmf`, `skin.dme` | default and per-world skins |
| `.dms` scripts (`telnet.dms`, `irc.dms`, `byond.dms`) | client-side alias/macro/command scripts (DM-like syntax with `#define`, `alias`, commands) |
| `key.txt` | Login keys/certificates (`BEGIN KEY`, `END KEY`, `Invalid key` diagnostics) |
| `cgicert.db`, `cgicert.str` | CGI certificate storage |
| `trusted.txt` | Explicit allow-list of DLL paths for external calls in safe mode |
| `localhub.db`, user cache/config | user configuration (`DungClient::UserDoConfig`, `EnumConfigOptions`) |
| world savefiles | versioned, safety-checked binary/text savefiles; locked paths, cyclic parent detection, auto-recovery/export (`_dms_export_text`) |

## 8. Configuration system

`utils/Config.cpp` / `DungClient::UserDoConfig` / `DungServer::ServerPrefs` provide
key/value user and server preferences (`UserConfigFile`, `GetBinFile`, `EnumConfigOptions`,
`DelUserConfig`). Config keys observed in strings include `config.*`, `tabs.color`,
`tabs.font`, `window`, `command`, `button`, `check`, `color`, `icon`, `image`, `pane`,
`style`, `type`, `defaultSkin`, `hub-address*`, `pager-port`, `steam` settings.
