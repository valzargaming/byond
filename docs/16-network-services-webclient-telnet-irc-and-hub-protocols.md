# 16 — Network services: HTTP/WebSocket, webclient, CGI, telnet, IRC, hub/pager

This document specifies the non-game wire surfaces that share Dream Daemon's
listen port or run through the hub/pager: HTTP/1.1 + WebSocket resource/WebRSC
server, HTML5 webclient pages/assets, `-CGI` mode, telnet/MUD mode, client-side
IRC mode, and hub/pager authentication/data-link traffic. It complements
[`04-server-architecture.md`](04-server-architecture.md) §6,
[`05-network-protocol.md`](05-network-protocol.md) §9, and
[`06-intermediate-and-storage.md`](06-intermediate-and-storage.md).

Evidence: `byondcore.dll` strings (`Slinkdef.cpp`, `Cgilink`, `HttpServer`,
`Webrsc.cpp`, `dtclink.cpp`), `cfg/telnet.dms`, `cfg/irc.dms`, shipped
reference `help/ref/info.html`, and the CHM manuals. Labels: **Proven** =
binary/strings/config, **Shipped reference** = documented behavior, **Inferred**
where only surrounding strings indicate intent.

---

## 1. Unified listen port and protocol detection

Dream Daemon accepts multiple protocols on the single world TCP port
(`DungServer::OpenServerPort` + `SocketLib`; `server/srvsock.cpp`/`slink.cpp`).
Protocol selection is based on the first bytes of the connection
(**Proven** strings; doc 04 §6):

1. **Flash cross-domain policy request**: literal `<policy-file-request/>` →
   response `<cross-domain-policy><allow-access-from domain="*" to-ports="*"/>
   </cross-domain-policy>` (strings `Failed to load client script` etc nearby;
   `crossdomain.xml` route also exists).
2. **HTTP**: starts with an HTTP method (`GET `, `POST `, `PUT `,
   `CONNECT`/`OPTIONS` etc as parsed); routes static resources, `/icon/`,
   `/cache/`, `/html/`, `/res/`, `/play`, `/play/`, `/query`, `/query/`,
   `/CGI`, WebSocket upgrade, etc.
3. **TELNET**: line-oriented text; server/client handle IAC negotiation and
   `telnet.dms` aliases.
4. **BYOND binary game protocol**: handshake message type `0x0001` (doc 05).
5. **Server-to-server / world links**: `SRV2SRV_MSG`, `Double response in
   SRV2SRV_MSG`, `Received PING from remote server`,
   `ServerToServer received unexpected msg %hu`, remote world connection tests.

Security/limits: `Possible denial of service attempt from %s`, `denial of service
attempt`, `Banned IP address %s for this session for %s`, `Forbidden`, `Not
Found`, `Internal Server Error`, `Request Entity Too Large` etc appear in HTTP
handling strings.

---

## 2. HTTP/1.1 & WebSocket service

### 2.1 Request/response features

**Proven** strings in `byondcore.dll`:

- HTTP request parsing: `Host:`, `Origin:`, `Accept-Encoding:`, `gzip`,
  `Content-Length`, `Content-Type:`, `Content-Encoding: gzip`,
  `Content-Range:`, `Cache-Control`, `Last-Modified`,
  `If-Modified-Since`/date format `%a, %d %b %Y %H:%M:%S GMT`, `Range:`,
  `Connection:`, `Cookie`, `Referer`?, `Authorization`? (headers emitted in
  responses at least: `Content-Length`, `Content-Type`,
  `Content-Disposition: inline; filename=`, `Content-Range: %u-%u/%u`,
  `Cache-Control: public, max-age=%u` / `no-cache` / `no-store`,
  `Access-Control-Allow-Origin: *`, `Location:`, `Set-cookie:`, `Retry-After`,
  `Connection: close`).
- Status/error strings: `HTTP/1.1 %u %s`, `HTTP/1.1 503 Service Unavailable`,
  `HTTP/1.1 %d %s`, `HTTP/1.1 101 Switching Protocols`, `Temporary Redirect`,
  `304 Not Modified` (`Not Modified`), `Malformed HTTP request.`,
  `Aborting CGI`, `Status: 400 Bad Request`, `Content-type: text/plain`.
- Compression: gzip handling with `zStream`; `Content-Encoding: gzip`; HTTP
  cache zip (`http_cache.rsc`, `HttpZipFile`, `Unexpected file conflict in
  HttpZipFile (%s).`, `Unexpected http status %u (%s) from %s`, `(Redirected
  from %s)`, `Failed to load from http cache`, `Failed to add to http cache`).
- `Range`/`Content-Range` partial responses and `304 Not Modified`
  caching; `Cache-Control: public, max-age=%u`, `no-cache`, `no-store`.
- Referrer/redirect handling in HTTP client used by `world.Export` (user-agent
  `Naett/1.0` observed in strings; host `http`/`https`).

### 2.2 WebSocket upgrade

**Proven** strings/algorithm:

```text
Sec-WebSocket-Key: <base64 key>
258EAFA5-E914-47DA-95CA-C5AB0DC85B11      (WebSocket GUID)
HTTP/1.1 101 Switching Protocols
Upgrade: websocket
Connection: Upgrade
Sec-WebSocket-Accept: <base64(sha1(key + GUID))>
```

Origin checks (`Origin:`), `Forbidden` rejection, `HTTP/1.1 101` switch;
WebSocket framing used for the webclient/browser and server-to-server/hub
links. `ByondHttpServer`/`ByondHttpServerLink`/`ByondHttpRequest` classes
implement parser/connection state (doc 06).

### 2.3 Resource/cache/static endpoints

**Proven** route/string fragments (prefix patterns observed in `Webrsc.cpp`/
HTTP handler strings):

| Route | Purpose |
|---|---|
| `/res/...` | embedded resource files/scripts/styles (`text/javascript`, `text/css`, gzip, range, cache-control) |
| `/cache/%u`, `/cache/%u.png`, `/cache/%u%s` | cached icon/image/resource by CRC/id (PNG proxy for icons) |
| `/icon/...` | icon HTTP proxy/cached DMI/PNG |
| `/html/...` | saved browser HTML pages / `html/` output files |
| `/play` and `/play/...` | HTML5 webclient bootstrap page/app assets |
| `/query`, `/query/...` | webclient/world query/status API |
| `/CGI` / `:browser` / `/cgi` | CGI execution and browser output endpoints |
| `/crossdomain.xml`, policy request | Flash/WebSocket cross-domain policy |
| `/` or other paths | static files from resource/cache or browser documents |

Strings: `Failed to add http file %s to %s`, `BYOND Error: failed to add http
file %s to %s`, `Cache-Control: no-store, no-cache, max-age=0`, `text/xml`,
`text/plain`, `text/html`, `text/javascript`, `image/png`/`.png`,
`application/x-www-form-urlencoded`, `multipart/form-data`, `Content-Disposition:
inline; filename=`, `Content-Range: %u-%u/%u`.

- HTTP server host binding responds with `Access-Control-Allow-Origin: *`.
- `HttpZipFile` supports compressed/cached file containers; conflict errors
  above.
- Server-side static output uses `PutCgiFile`, resource cache `ReadCacheItem`,
  `byond.rsc`, `.dyn.rsc`, `html/`, `cache/` (also doc 06).

---

## 3. Webclient (`-webclient` / browser client)

**Proven** strings + Shipped reference:

- Server options: `-webclient` / `-nowebclient` (Dream Daemon options; `www`
  / `webclient` flags in strings), `No files for webclient found in %s`, `webclient
  users can visit this address to play:`, `Or this code can be embedded:
  <iframe src="%s" width=640 height=480></iframe>`.
- `/play` serves an HTML page styled to fill the window, containing a `<div
  id=skin style="...">`, script loader markers
  `<script>try{window.parent.postMessage('scripts:\nbegin\n','*');}catch(_){}
  </script>` and `/res/*.js`, `/res/*.dart.js` assets, CSS reset style block,
  skin JSON/HTML parameters, `No files for webclient found in %s`.
- Client-side protocol bridge in browser uses `byond://` links, JS `BYOND`
  object (`winset`/`winget`/`command`/`topic`), WebSocket connection to the
  world, `/query` polling, `/icon/` + `/cache/` images, `/html/` pages,
  `window.parent.postMessage(...)`.
- Server routes for `.js`/`.dart.js` files, `/res/`, `/query`; browser options
  enable/disable devtools/find/reload/zoom etc (doc 11).
- Webclient clients are tracked separately in server connection list (`webclient
  users...`, `-webclient`); output formatting translates DM HTML/CSS subset to
  browser HTML (doc 11 §5.7).
- `webclient`/`webclient users` strings in `DungServer`/`Slinkdef.cpp`: during
  tick/client loop map/resource updates are delivered to webclient connections
  via WebSocket or long-poll.

---

## 4. CGI mode (`-cgi`, `-CGI`, `/CGI`)

**Proven** strings and behavior:

- CLI/server flags: `-CGI` / `-cgi`; `world.OpenPort`/CGI link; CGI execution
  supports one request per world process invocation or persistent server route.
- Environment passed to `world.Topic`/DM CGI context: `SCRIPT_NAME`,
  `REMOTE_USER`, `REQUEST_METHOD`, `CONTENT_LENGTH`, `CONTENT_TYPE`,
  `HTTP_COOKIE`, `QUERY_STRING`, `REMOTE_ADDR`, `SERVER_NAME`, `SERVER_PORT`,
  `PATH_INFO`, `Host`, `Origin`, `Accept-Encoding`.
- Request methods: `GET`, `POST`, `PUT` (strings `get`, `post`, `PUT`, `POST`,
  `CGI Error: unexpected HTTP request method: %s`); body parsing for
  `application/x-www-form-urlencoded` and `multipart/form-data`
  (`boundary`, `Content-Disposition:`, `filename`, multipart errors
  `Premature terminal multipart boundary`, `Unterminated multipart boundary`,
  `Unexpected EOF (missing %ld bytes)`, `Expected multipart boundary`,
  `Multipart header overflow`, `Unexpected multipart boundary`,
  `CGI Error: malformed multipart POST!`, `CGI Error: failure to write
  multipart POST!`).
- POST form data must be an associative list (`POST form data name ... is not
  text`, `is not valid for POST form data`, `POST request must send an
  associative list`); `PUT` body support.
- Response: `Status: 400 Bad Request`, `Content-type: text/plain`,
  `Content-Type: text/plain; charset=UTF-8`, `Content-Length`,
  `Aborting CGI`, `Double response in ...`.
- Authentication/certification cookies:
  `byondcert`, `byondcertexp`, `sbyondcert`, `byondcert.db`, `byondcert.str`,
  `domain=`, `Login` redirects to `https://secure.byond.com/login.cgi/` with
  `?login=1;url=...`, `%s?login=%d;url=...`, `?login=1;url=%s...`,
  `Set-cookie: %s=%s; %s...path=/`; `noscript` fallback link; certificate key
  validation `Invalid byondcert key data (%s)`, `Unable to determine
  certification domain`, `Failed to certify`.
- `world.Topic()` handles CGI requests and returns response; `world.Export`/HTTP
  client supports GET/POST/PUT/PATCH/DELETE (per reference: HTTPS/other methods
  since 516.1664).

---

## 5. Telnet / MUD terminal mode

**Proven** strings/config + **Shipped reference**:

- Client-side telnet connection (`telnet://host:port` or `client.connection =
  telnet`/`telnet.dms` post-connection script). `telnet.dms` defines aliases
  for `.north`, `.south`, `.east`, `.west`, diagonals, `.center`, a `>` prompt,
  and `PASSWORD_TRIGGER "assword:"`.
- Telnet protocol handling strings:
  - `Telnet command: %hx`, `Telnet option: %hx,%hx`,
    `Unhandled telnet command: %hx`, `Unhandled telnet option: %hx,%hx`,
    `Telnet SB incorrectly terminated`, `Telnet message underflow!`.
  - Client `telnet` mode treats the server stream as terminal text/HTML:
    - Supports BBS/ANSI-ish tags: `<B>`, `<U>`, `<FONT COLOR=%s>`, `</FONT>`,
      `GRAY`, `RED`, `GREEN`, `YELLOW`, `BLUE`, `PURPLE`, `AQUA`, `BLACK`,
      `<BEEP>`, `<CONTINUED>`.
    - Terminal escape code parser: `Terminal escape code params overflow`,
      `Unhandled terminal escape code '%c'`, `<SPAN CLASS='system irc'>...`.
  - Password hiding via `PASSWORD_TRIGGER`; `client.script` sets
    `command_text` (`"> "` in telnet.dms), styles (`<STYLE>`), aliases/macros.
  - Server accepts telnet connections on the game port (`dd.exe`/`dreamdaemon`
    strings `Telnet `, `telnet.dms`, `server msg type`, `Text` map mode?) and
    maps line commands/text output to the world (`client.connection ==
    "telnet"` / `"seeker"` / others in `DungServer`; webclient/telnet flags in
    player diagnostics).
- Server `/CGI` and telnet connections share line/command handling in
  `DungServer`/`Slink`; `BYOND Error: your BYOND system is too far out of date`
  messages may be sent to old clients.

---

## 6. IRC mode (client-side)

**Proven** strings + `cfg/irc.dms`:

- Client connects to IRC-type worlds using `irc.dms` post-connection script
  (automatically executed on IRC connections unless another script is used).
- `irc.dms` defines style `<STYLE>.irc {color: aqua}</STYLE>` and aliases:
  `admin`, `away`, `bye`, `channel`, `date`, `exit`, `info`, `invite`, `join`,
  `JOIN` (hidden), `kick`, `links`, `list`, `lusers`, `msg`, `MSG` (hidden),
  `privmsg`, `mode`, `motd`, `names`, `nick`, `NICK` (hidden), `quit`,
  `signoff`, `stats`, `summon`, `time`, `topic`, `users`, `version`, `who`,
  `whois`, `whowas`; `set desc = ...` help; `return` maps to IRC commands
  (e.g. `AWAY :[message]`, `JOIN [channel]`, `PRIVMSG [nicknames] :[message]`,
  `KICK [channel] [user] :[comment]`, `TOPIC [channel] :[topic]`).
- IRC protocol strings in `byondcore.dll`: `NOTICE`, `PRIVMSG`, `NICK`,
  `JOIN`, `PART`, `PING`, `PONG %.50s`, `PONG`, `PRIVMSG `, `MSG `, `You must
  join a channel first!`, `NICK `, `USER `, ` byond.com`, `Waiting for response
  from host...`, `JOIN `, `IRC connection failed.`, `Invalid URL`, `telnet`
  and `irc` connection types.
- Client parses IRC numeric/text messages and formats them into terminal
  output (`<SPAN CLASS='system irc'>%s%s%s</SPAN> %s`, `<CONTINUED>` etc),
  handles IRC channels/topic/user lists, `client.connection == "irc"` (or
  connection type string), and uses the same command/alias/macro engine as
  telnet with `.dms` scripts (`command_text` etc).
- The server side has no special IRC server; IRC is a client connection
  script/mode into worlds/bridges that expose IRC-like text behavior (or a
  dedicated IRC world implementation).

---

## 7. Hub and Pager data-link protocol

### 7.1 Endpoints and certificates

**Proven** strings in `byondcore` (`net/dtclink.cpp`/hub code):

- Hub hostname `hub.byond.com` (ports 6001/20002 defaults; `HubPorts` at
  `http://www.byond.com/HubPorts`, alternate hub/address config keys
  `hub-address`, `hub-address-known`, `hub-address-time`, `alternate-hub`).
- Login/cert endpoints: `https://secure.byond.com/login.cgi/`,
  `http://www.byond.com/games/`, `http://www.byond.com/play/`,
  `http://www.byond.com/embed/`, `https://secure.byond.com/...`, `byond.com`
  domain suffix checks.
- Certificate/cookie fields: `key=`, `pwd=`, `ctime=%llx`, `;pp=`,
  `gender=`, `domain=`, `expires=`, `sbyondcert`, `byondcert`,
  `byondcertexp`, `Set-cookie:`, `login=1;url=`, `;url=`,
  `;auto_reroute=1`, `Temporary Redirect`, `Location: http://%s:%d`.
- Login-key file/crypto strings: `BEGIN KEY`, `END KEY`, `BEGIN KEY Guest`,
  `Guest-%u`, `Password failed to decrypt roving key`,
  `Failed to read key data`, `Corrupt key file!`, `Incorrect password.`,
  `key=%x;pwd=%s;ctime=%llx`, `Pct` encryption levels
  (`PwordCryptLevel`), roving keys.
- Steam login strings: `SteamLogins`, `steam`, `SteamUser021`,
  `SteamFriends017`, `STEAMUSERSTATS_INTERFACE_VERSION012`,
  `STEAMAPPS_INTERFACE_VERSION008`, `steam_api.dll`, `steam ticket` data
  exchange with hub (`ClientHubInfoExchange`, `ClientMedalAction`).

### 7.2 Pager data-link messages

**Proven** from `06-intermediate-and-storage.md` and disassembly/string tables:

- Pager/hub uses `Msg`-like containers and cipher/logging:
  `Pager msg type=%hu,length=%u`, `hub msg type=%hu, length=%u`,
  `hub msg too long`, `Pager socket connected`, `Pager connection failed`,
  `BYOND Hub: Access denied!`, `BYOND Hub: connection failed.`.
- Pager command strings passed in `dtclink.cpp`:
  `guild:`, `friend:`, `cofriend:`, `unfriend:`, `foe:`, `unfoe:`, `lookup:`,
  `online:`, `offline:`, `world:`, `status:`, `desc:`, `players:`, `host:`,
  `world_flags:`, `delfile:`, `hubfile:`, `title:`, `url:`, `clear:`,
  `clear worlds:`, etc.; hub/login/download/install fields `login`, `info`,
  `download`, `title`, `ziplen`, `hubpath`, `installing`, `version`,
  `person`, `upgrade`, `install`, `version=`, `include`, `remote`, `live`,
  `local_update`, `hub`, `uninstall`, `join`.
- Hub/pager cache database schema (`LocalDB` SQLite) in doc 06/tables:
  `hub`, `user`, `live`, `server`, `hub_pic`, `medal`, `user_medal`, etc.
- Writes/updates from hub server code interact with world authorization:
  `AllowGuestLogin_SIO`, `ClientGetPassport`, `ClientHubInfoExchange`,
  `ClientMedalAction`, `ClientSetHostingVisibility`, `FindHubUpdate`,
  `RequestStatus`, `SendMessageFromHost`, `CheckPassport`
  (**Proven** `DungClientServer`/`DungServer` exports).

### 7.3 World-to-world `Export`/HTTP client

**Proven** reference/strings:

- `world.Export(Addr, File, Persist, Clients, Method)` supports:
  - BYOND server addresses `byond://host?topic` (Topic request to remote
    world; optional file transfer/savefile; persistent connection via
    `Persist`; clients list passed as keys).
  - HTTP/HTTPS `http://`/`https://` with GET/POST/PUT and other methods (since
    516.1664); returns header list with `STATUS` and `CONTENT`; POST form data
    is associative list; uses `Naett/1.0` HTTP client strings and gzip/HTTP
    cache.
- Server-to-server HTTP connection tests and `SRV2SRV_MSG` wrappers are
  handled in `slink.cpp`; response ambiguity error `Double response in
  SRV2SRV_MSG`.

---

## 8. Cross-reference and unknowns

- **Proven**: protocol detection strings, HTTP headers/routes/status codes,
  WebSocket handshake GUID, webclient page/scripts/res paths, CGI env/multipart
  errors, telnet/IRC protocol strings and scripts, hub endpoints/cookies/pager
  command prefixes, world.Export methods.
- **Shipped reference**: CGI/HTTP Export semantics, webclient embed/iframe and
  browser/JS bridge, telnet/IRC script behavior, hub friend/pager features.
- **Inferred**: exact mapping of every HTTP route string to handler (some route
  strings are templates/format fragments); exact IRC parser state machine beyond
  strings/aliases; exact webclient transport choice (WebSocket vs long-poll) per
  operation; private hub message opcode numbers (not decoded in this pass).
- **Unknown**: full hub/pager message payload schemas (message types not mapped
  one-by-one), exact certificate signature format beyond cookie/redirect
  strings, and whether legacy Flash/CrossDomain endpoints are used by current
  browsers.
