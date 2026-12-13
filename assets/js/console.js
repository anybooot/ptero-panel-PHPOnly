/**
 * Pterodactyl Panel - Console & Wings WebSocket Client
 */

class ServerConsole {
    constructor(serverUuid, serverId) {
        this.serverUuid = serverUuid;
        this.serverId = serverId;
        this.socket = null;
        this.token = null;
        this.socketUrl = null;
        this.terminalWindow = document.getElementById('terminal-window');
        this.commandInput = document.getElementById('terminal-command-input');
        this.statusBadge = document.getElementById('server-status-badge');
        this.history = JSON.parse(localStorage.getItem(`cmd_history_${this.serverUuid}`) || '[]');
        this.historyIndex = this.history.length;
        this.reconnectTimer = null;
        this.autoScroll = true;
        this.storageKey = `server_console_buffer_${this.serverUuid}`;
        this.storedLinesKey = `server_console_lines_${this.serverUuid}`;
        this.storedLines = [];
        this.isReplayingLogs = false;
        this.replayBatch = [];
        this.replayTimer = null;
        this.lastReportedStatus = null;
        this.isUnloading = false;
        this.isPowerPending = false;
        this.isInstalling = (this.terminalWindow && this.terminalWindow.getAttribute('data-server-status') === 'installing')
            || (this.statusBadge && this.statusBadge.textContent.trim().toLowerCase() === 'installing');
        this.installFinished = false;
        this.installStartTime = this.isInstalling ? Date.now() : null;
        this.installTimer = null;
        this.installStepCount = 0;

        this.init();
    }

    async init() {
        this.restoreBuffer();
        this.bindEvents();
        if (this.isInstalling) {
            this.showInstallBanner('Waiting for installer output...');
        }
        await this.connect();
    }

    restoreBuffer() {
        if (!this.terminalWindow) return;
        try {
            const savedHtml = sessionStorage.getItem(this.storageKey);
            const savedLines = sessionStorage.getItem(this.storedLinesKey);
            if (savedLines) {
                this.storedLines = JSON.parse(savedLines);
                if (!Array.isArray(this.storedLines)) {
                    this.storedLines = [];
                }
            }
            if (savedHtml) {
                // Clean out any historical connection info lines
                const cleaned = savedHtml.replace(/<div[^>]*>.*?Connecting to the node.*?<\/div>/gi, '')
                                         .replace(/<div[^>]*>.*?Connected to the node.*?<\/div>/gi, '');
                this.terminalWindow.innerHTML = cleaned;
                this.terminalWindow.scrollTop = this.terminalWindow.scrollHeight;
            }
        } catch (e) {
            this.storedLines = [];
        }
    }

    persistBuffer() {
        if (!this.terminalWindow) return;
        try {
            // Cap at 500 lines to avoid sessionStorage limits while maintaining deep history
            while (this.terminalWindow.children.length > 500) {
                this.terminalWindow.removeChild(this.terminalWindow.firstChild);
            }
            if (this.storedLines.length > 500) {
                this.storedLines = this.storedLines.slice(-500);
            }
            sessionStorage.setItem(this.storageKey, this.terminalWindow.innerHTML);
            sessionStorage.setItem(this.storedLinesKey, JSON.stringify(this.storedLines));
        } catch (e) {}
    }

    bindEvents() {
        // Auto-scroll toggle on user manual scroll
        if (this.terminalWindow) {
            this.terminalWindow.addEventListener('scroll', () => {
                const threshold = 30;
                const atBottom = this.terminalWindow.scrollHeight - this.terminalWindow.scrollTop - this.terminalWindow.clientHeight <= threshold;
                this.autoScroll = atBottom;
            });
        }

        // Clear console button
        const clearBtn = document.getElementById('btn-clear-console');
        if (clearBtn) {
            clearBtn.addEventListener('click', (e) => {
                e.preventDefault();
                this.clearConsole();
            });
        }

        // Terminal command input
        if (this.commandInput) {
            this.commandInput.addEventListener('keydown', (e) => {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    this.sendCommand();
                } else if (e.key === 'ArrowUp') {
                    e.preventDefault();
                    if (this.historyIndex > 0) {
                        this.historyIndex--;
                        this.commandInput.value = this.history[this.historyIndex] || '';
                    }
                } else if (e.key === 'ArrowDown') {
                    e.preventDefault();
                    if (this.historyIndex < this.history.length - 1) {
                        this.historyIndex++;
                        this.commandInput.value = this.history[this.historyIndex] || '';
                    } else {
                        this.historyIndex = this.history.length;
                        this.commandInput.value = '';
                    }
                }
            });
        }

        // Power buttons
        document.querySelectorAll('[data-power-action]').forEach(btn => {
            btn.addEventListener('click', () => {
                const action = btn.getAttribute('data-power-action');
                this.sendPower(action);
            });
        });

        const cleanup = () => {
            this.isUnloading = true;
            clearTimeout(this.reconnectTimer);
            clearTimeout(this.replayTimer);
            clearInterval(this.installTimer);
            if (this.socket) {
                try { this.socket.close(); } catch (e) {}
            }
        };
        window.addEventListener('pagehide', cleanup);
        window.addEventListener('beforeunload', cleanup);
    }

    async connect() {
        try {
            const data = await App.request(`/api/client/servers/${this.serverUuid}/websocket`).catch(() => null);
            if (!data || data.reachable === false || data.error) {
                this.showNodeUnreachable();
                clearTimeout(this.reconnectTimer);
                this.reconnectTimer = setTimeout(() => this.connect(), 10000);
                return;
            }
            if (!data.data || !data.data.socket) {
                this.showNodeUnreachable();
                return;
            }

            this.token = data.data.token;
            this.socketUrl = data.data.socket;

            this.socket = new WebSocket(this.socketUrl);

            this.socket.onopen = () => {
                this.sendEvent('auth', [this.token]);
            };

            this.socket.onmessage = (event) => {
                this.handleMessage(event.data);
            };

            this.socket.onclose = () => {
                if (this.isUnloading) return;
                clearTimeout(this.reconnectTimer);
                this.reconnectTimer = setTimeout(() => this.connect(), 5000);
            };

            this.socket.onerror = () => {
                // Silently attempt reconnect in background - do not spam console
            };
        } catch (e) {
            this.showNodeUnreachable();
            clearTimeout(this.reconnectTimer);
            this.reconnectTimer = setTimeout(() => this.connect(), 10000);
        }
    }

    showNodeUnreachable() {
        this.updateStatus('offline');
        if (!this.terminalWindow) return;
        const lastLine = this.terminalWindow.lastElementChild;
        if (lastLine && lastLine.textContent.includes('Unable to reach the node.')) {
            return;
        }
        const line = document.createElement('div');
        line.className = 'terminal-line terminal-system-line';
        line.innerHTML = '<span style="color: #ef4444; font-weight: 600;">Unable to reach the node.</span>';
        this.terminalWindow.appendChild(line);
        if (this.autoScroll) {
            this.terminalWindow.scrollTop = this.terminalWindow.scrollHeight;
        }
    }

    sendEvent(event, args = []) {
        if (this.socket && this.socket.readyState === WebSocket.OPEN) {
            this.socket.send(JSON.stringify({ event, args }));
        }
    }

    handleMessage(raw) {
        try {
            const data = JSON.parse(raw);
            const event = data.event;
            const args = data.args || [];

            switch (event) {
                case 'auth success':
                    this.isReplayingLogs = true;
                    this.replayBatch = [];
                    clearTimeout(this.replayTimer);
                    this.sendEvent('send logs');
                    this.sendEvent('send stats');

                    // If no logs arrive within 350ms, finalize replay
                    this.replayTimer = setTimeout(() => {
                        this.flushReplayLogs();
                    }, 350);
                    break;

                case 'status':
                    this.updateStatus(args[0]);
                    break;

                case 'console output':
                    if (this.isReplayingLogs) {
                        this.replayBatch.push(args[0]);
                        clearTimeout(this.replayTimer);
                        this.replayTimer = setTimeout(() => {
                            this.flushReplayLogs();
                        }, 120);
                    } else {
                        this.appendConsole(args[0]);
                    }
                    break;

                case 'stats':
                    if (window.ServerStats && typeof window.ServerStats.update === 'function') {
                        try {
                            const statsObj = typeof args[0] === 'string' ? JSON.parse(args[0]) : args[0];
                            window.ServerStats.update(statsObj);
                        } catch (e) {}
                    }
                    break;

                case 'install started':
                    this.installFinished = false;
                    this.showInstallBanner('Starting installation...');
                    this.updateStatus('installing');
                    this.log('Server installation has started...', 'ansi-cyan');
                    break;

                case 'install completed':
                    this.installFinished = true;
                    this.hideInstallBanner();
                    this.log('Installation completed! Starting server...', 'ansi-green');
                    this.updateStatus('starting');
                    break;

                case 'install output':
                    if (args[0]) {
                        if (this.isInstalling && !this.installFinished) {
                            this.updateInstallStep(String(args[0]));
                        }
                        this.appendConsole(args[0]);
                    }
                    break;

                case 'daemon message':
                    if (args[0]) {
                        this.appendConsole(args[0]);
                    }
                    break;

                case 'jwt error':
                case 'daemon error':
                    if (args[0]) {
                        this.log(`Daemon error: ${args[0]}`, 'ansi-red');
                    }
                    break;

                case 'token expiring':
                    App.request(`/api/client/servers/${this.serverUuid}/websocket`).then(res => {
                        if (res && res.data && res.data.token) {
                            this.sendEvent('auth', [res.data.token]);
                        }
                    }).catch(() => {});
                    break;

                case 'token expired':
                    this.connect();
                    break;
            }
        } catch (e) {}
    }

    showInstallBanner(stepText = 'Installing server...') {
        this.isInstalling = true;
        if (!this.installStartTime) {
            this.installStartTime = Date.now();
        }
        const banner = document.getElementById('server-install-banner');
        const stepEl = document.getElementById('install-step-text');
        const timerEl = document.getElementById('install-elapsed-text');
        if (banner) banner.style.display = 'block';
        if (stepEl && stepText) stepEl.textContent = stepText;

        const updateTimer = () => {
            if (!timerEl || !this.installStartTime) return;
            const secs = Math.max(0, Math.floor((Date.now() - this.installStartTime) / 1000));
            const mm = String(Math.floor(secs / 60)).padStart(2, '0');
            const ss = String(secs % 60).padStart(2, '0');
            timerEl.textContent = `${mm}:${ss}`;
        };
        updateTimer();
        clearInterval(this.installTimer);
        this.installTimer = setInterval(updateTimer, 1000);
    }

    updateInstallStep(rawLine) {
        if (!this.isInstalling || this.installFinished) {
            return;
        }
        this.installStepCount++;
        const clean = rawLine.replace(/\x1b\[[0-9;]*m/g, '').trim();
        const stepEl = document.getElementById('install-step-text');
        const barEl = document.getElementById('install-progress-bar');

        if (stepEl && clean) {
            const lower = clean.toLowerCase();
            if (lower.includes('download') || lower.includes('curl') || lower.includes('wget')) {
                stepEl.textContent = 'Downloading server files...';
                if (barEl) barEl.style.width = '40%';
            } else if (lower.includes('extract') || lower.includes('unzip') || lower.includes('tar ')) {
                stepEl.textContent = 'Extracting archive...';
                if (barEl) barEl.style.width = '65%';
            } else if (lower.includes('install') || lower.includes('npm') || lower.includes('pip') || lower.includes('apt')) {
                stepEl.textContent = 'Installing dependencies...';
                if (barEl) barEl.style.width = '75%';
            } else if (lower.includes('complete') || lower.includes('finished') || lower.includes('done')) {
                stepEl.textContent = 'Finalizing installation...';
                if (barEl) barEl.style.width = '92%';
            } else if (clean.length > 3) {
                stepEl.textContent = clean.length > 90 ? clean.slice(0, 87) + '...' : clean;
                if (barEl) {
                    const pct = Math.min(88, 15 + Math.round(this.installStepCount * 1.5));
                    barEl.style.width = `${pct}%`;
                }
            }
        }
    }

    hideInstallBanner() {
        this.isInstalling = false;
        this.installFinished = true;
        this.installStartTime = null;
        this.installStepCount = 0;
        clearInterval(this.installTimer);
        const banner = document.getElementById('server-install-banner');
        const barEl = document.getElementById('install-progress-bar');
        if (barEl) barEl.style.width = '100%';
        if (banner) {
            banner.style.display = 'none';
        }
    }

    updateStatus(status) {
        if (!status) status = 'offline';
        const norm = String(status).toLowerCase();

        // Hide install banner immediately once the server enters a real runtime state
        if (this.isInstalling && (norm === 'running' || norm === 'starting' || norm === 'stopping')) {
            this.hideInstallBanner();
        }
        // Keep displaying installing only while Wings hasn't finished installing
        if (this.isInstalling && !this.installFinished && norm === 'offline') {
            status = 'installing';
        }

        if (this.statusBadge) {
            this.statusBadge.textContent = status;
            this.statusBadge.className = 'badge';

            if (status === 'running') {
                this.statusBadge.classList.add('badge-success');
            } else if (status === 'starting') {
                this.statusBadge.classList.add('badge-warning');
            } else if (status === 'installing') {
                this.statusBadge.classList.add('badge-info');
                this.statusBadge.style.backgroundColor = 'rgba(59, 130, 246, 0.18)';
                this.statusBadge.style.color = '#60a5fa';
                this.statusBadge.style.borderColor = 'rgba(59, 130, 246, 0.4)';
            } else if (status === 'stopping' || status === 'install_failed' || status === 'reinstall_failed') {
                this.statusBadge.classList.add('badge-danger');
            } else {
                this.statusBadge.classList.add('badge-secondary');
            }

            if (status !== 'installing') {
                this.statusBadge.style.backgroundColor = '';
                this.statusBadge.style.color = '';
                this.statusBadge.style.borderColor = '';
            }
        }

        // Also update any status dots if present
        const statusDots = document.querySelectorAll('#stat-status-dot, .stat-status-dot, .status-pulse-dot');
        const dotColor = status === 'running'
            ? '#10b981'
            : (status === 'starting'
                ? '#f59e0b'
                : (status === 'installing'
                    ? '#3b82f6'
                    : (status === 'stopping' || status === 'install_failed' || status === 'reinstall_failed'
                        ? '#ef4444'
                        : '#64748b')));
        statusDots.forEach(dot => {
            dot.style.backgroundColor = dotColor;
        });

        // Notify backend only when status actually changed (and don't send 'installing' to updateStatus)
        if (['running', 'starting', 'stopping', 'offline'].includes(status) && this.lastReportedStatus !== status) {
            this.lastReportedStatus = status;
            try {
                App.request(`/api/client/servers/${this.serverUuid}/status`, {
                    method: 'POST',
                    body: { status }
                }).catch(() => {});
            } catch (e) {}
        }
    }

    flushReplayLogs() {
        if (!this.isReplayingLogs) return;
        this.isReplayingLogs = false;
        clearTimeout(this.replayTimer);

        if (!this.replayBatch || this.replayBatch.length === 0) {
            return;
        }

        // Split all incoming replay chunks into clean lines
        const incomingLines = [];
        for (const chunk of this.replayBatch) {
            if (chunk === undefined || chunk === null) continue;
            const split = String(chunk).split(/\r?\n/);
            for (let i = 0; i < split.length; i++) {
                const line = split[i];
                if (line === '' && i === split.length - 1 && split.length > 1) continue;
                incomingLines.push(line);
            }
        }

        if (incomingLines.length === 0) return;

        // If no stored lines exist yet (e.g. initial visit), render all lines
        if (!this.storedLines || this.storedLines.length === 0) {
            for (const line of incomingLines) {
                this.appendLineDirect(line);
            }
            this.persistBuffer();
            return;
        }

        // Find largest overlap k where incomingLines[0 ... k-1] matches the end of storedLines
        const maxK = Math.min(this.storedLines.length, incomingLines.length);
        let overlap = 0;
        for (let k = maxK; k >= 1; k--) {
            let match = true;
            for (let i = 0; i < k; i++) {
                if (this.storedLines[this.storedLines.length - k + i] !== incomingLines[i]) {
                    match = false;
                    break;
                }
            }
            if (match) {
                overlap = k;
                break;
            }
        }

        // Only append lines that appeared strictly AFTER the overlap!
        const newLines = incomingLines.slice(overlap);
        for (const line of newLines) {
            this.appendLineDirect(line);
        }
        this.persistBuffer();
    }

    appendLineDirect(rawLine) {
        if (!this.terminalWindow) return;
        const line = document.createElement('div');
        line.className = 'terminal-line';
        line.innerHTML = this.parseAnsiLine(rawLine);
        this.terminalWindow.appendChild(line);

        this.storedLines.push(rawLine);
        if (this.autoScroll) {
            this.terminalWindow.scrollTop = this.terminalWindow.scrollHeight;
        }
    }

    appendConsole(text) {
        if (!this.terminalWindow || text === undefined || text === null) return;
        const lines = String(text).split(/\r?\n/);
        for (let i = 0; i < lines.length; i++) {
            const rawLine = lines[i];
            if (rawLine === '' && i === lines.length - 1 && lines.length > 1) continue;
            this.appendLineDirect(rawLine);
        }
        this.persistBuffer();
    }

    log(text, cssClass = '') {
        if (!this.terminalWindow) return;
        const line = document.createElement('div');
        line.className = 'terminal-line terminal-system-line';

        const prefix = document.createElement('span');
        prefix.className = 'terminal-system-badge';
        prefix.textContent = '[' + (window.PterodactylAppName || 'Pterodactyl') + '] ';
        line.appendChild(prefix);

        const content = document.createElement('span');
        if (cssClass) {
            content.className = cssClass;
        }
        content.textContent = text;
        line.appendChild(content);

        this.terminalWindow.appendChild(line);

        if (this.autoScroll) {
            this.terminalWindow.scrollTop = this.terminalWindow.scrollHeight;
        }
        this.persistBuffer();
    }

    parseAnsiLine(rawLine) {
        if (!rawLine) return '';

        // 1. Strip carriage returns, leading [m / \x1b[m / stray spaces
        let line = rawLine.replace(/\r+/g, '');
        line = line.replace(/^\s*(?:\u001b|\x1b)?\[m\s*/, '');
        line = line.replace(/(?:\u001b|\x1b)?\[m\s*(?=\[|\b)/g, '');
        line = line.replace(/[\u001b\x1b](?!\[)/g, '');

        // 2. HTML escape
        let html = line.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

        // 3. Minecraft section sign color codes (§0 - §f, §r, §l, etc.)
        const mcColorMap = {
            '0': 'ansi-black', '1': 'ansi-blue', '2': 'ansi-green', '3': 'ansi-cyan',
            '4': 'ansi-red', '5': 'ansi-magenta', '6': 'ansi-yellow', '7': 'ansi-white',
            '8': 'ansi-bright-black', '9': 'ansi-bright-blue', 'a': 'ansi-bright-green',
            'b': 'ansi-bright-cyan', 'c': 'ansi-bright-red', 'd': 'ansi-bright-magenta',
            'e': 'ansi-bright-yellow', 'f': 'ansi-bright-white', 'l': 'ansi-bold',
            'o': 'ansi-italic', 'n': 'ansi-underline', 'r': 'reset'
        };
        html = html.replace(/§([0-9a-fk-or])/gi, (m, code) => {
            const c = code.toLowerCase();
            if (c === 'r') return '</span>';
            const cls = mcColorMap[c];
            return cls ? `<span class="${cls}">` : '';
        });

        // 4. ANSI 16/256-color map
        const colorMap = {
            30: 'ansi-black', 31: 'ansi-red', 32: 'ansi-green', 33: 'ansi-yellow',
            34: 'ansi-blue', 35: 'ansi-magenta', 36: 'ansi-cyan', 37: 'ansi-white',
            90: 'ansi-bright-black', 91: 'ansi-bright-red', 92: 'ansi-bright-green', 93: 'ansi-bright-yellow',
            94: 'ansi-bright-blue', 95: 'ansi-bright-magenta', 96: 'ansi-bright-cyan', 97: 'ansi-bright-white',
            40: 'ansi-bg-black', 41: 'ansi-bg-red', 42: 'ansi-bg-green', 43: 'ansi-bg-yellow',
            44: 'ansi-bg-blue', 45: 'ansi-bg-magenta', 46: 'ansi-bg-cyan', 47: 'ansi-bg-white',
            1: 'ansi-bold', 2: 'ansi-dim', 3: 'ansi-italic', 4: 'ansi-underline'
        };

        // Note: * instead of + ensures \u001b[m (empty codes) matches and acts as reset!
        html = html.replace(/(?:\u001b|\x1b)\[([0-9;]*)m/g, (match, codes) => {
            if (!codes || codes === '0' || codes === '') {
                return '</span>';
            }
            const parts = codes.split(';');
            if (parts.includes('0')) {
                return '</span>';
            }
            const classes = parts.map(c => colorMap[c] || '').filter(Boolean).join(' ');
            return classes ? `<span class="${classes}">` : '';
        });

        // 5. Clean up any remaining mangled ANSI artifacts (e.g. stray [0m, [33m)
        html = html.replace(/(?:^|\s+)\[[0-9;]*m\s*/g, ' ');

        // 6. Intelligent log level styling: if line contains WARN/ERROR or Paper warning banner
        const plain = html.replace(/<[^>]+>/g, '').trim();
        const isWarn = /\b(?:WARN|WARNING)\b/i.test(plain) || /^\*{10,}$/.test(plain);
        const isError = /\b(?:ERROR|FATAL|Exception|Severe)\b/i.test(plain);

        if (isWarn) {
            if (!html.includes('ansi-yellow') && !html.includes('ansi-bright-yellow')) {
                html = `<span class="ansi-yellow">${html}</span>`;
            }
        } else if (isError) {
            if (!html.includes('ansi-red') && !html.includes('ansi-bright-red')) {
                html = `<span class="ansi-red">${html}</span>`;
            }
        }

        // 7. Make URLs clickable links
        html = html.replace(/(https?:\/\/[^\s<"']+)/g, '<a href="$1" target="_blank" rel="noopener noreferrer" style="color: #cbd5e1; text-decoration: underline;">$1</a>');

        return html;
    }

    parseAnsi(input) {
        if (!input) return '';
        return input.split(/\r?\n/).map(l => this.parseAnsiLine(l)).join('\n');
    }

    clearConsole() {
        if (this.terminalWindow) {
            this.terminalWindow.innerHTML = '';
            this.storedLines = [];
            try {
                sessionStorage.removeItem(this.storageKey);
                sessionStorage.removeItem(this.storedLinesKey);
            } catch (e) {}
        }
    }

    sendCommand() {
        const cmd = this.commandInput.value.trim();
        if (!cmd) return;

        if (cmd.toLowerCase() === 'clear' || cmd.toLowerCase() === 'cls') {
            this.clearConsole();
            this.commandInput.value = '';
            return;
        }

        this.history.push(cmd);
        if (this.history.length > 50) this.history.shift();
        localStorage.setItem(`cmd_history_${this.serverUuid}`, JSON.stringify(this.history));
        this.historyIndex = this.history.length;

        if (this.socket && this.socket.readyState === WebSocket.OPEN) {
            this.sendEvent('send command', [cmd]);
        } else {
            App.request(`/api/client/servers/${this.serverUuid}/command`, {
                method: 'POST',
                body: { command: cmd }
            }).then(res => {
                if (res && res.error) {
                    this.showNodeUnreachable();
                    App.toast('Unable to reach the node.', 'danger');
                }
            }).catch(() => {
                this.showNodeUnreachable();
                App.toast('Unable to reach the node.', 'danger');
            });
        }

        this.commandInput.value = '';
    }

    sendPower(action) {
        if (this.isPowerPending) {
            App.toast('A power action is already being processed. Please wait a moment.', 'info');
            return;
        }
        if (this.isInstalling && action !== 'kill') {
            App.toast('Server is currently installing. Please wait for installation to finish.', 'info');
            return;
        }

        this.isPowerPending = true;
        setTimeout(() => { this.isPowerPending = false; }, 1500);

        // Send power action ONCE through panel backend (prevents Wings "locker: cannot acquire lock, already locked" race)
        App.request(`/api/client/servers/${this.serverUuid}/power`, {
            method: 'POST',
            body: { action }
        }).then(res => {
            if (res && res.error) {
                App.toast(res.error, 'danger');
                this.log(res.error, 'ansi-yellow');
            } else {
                App.toast(`Signal '${action}' sent to server.`, 'info');
                if (action === 'kill' || (action === 'stop' && res && res.status === 'offline')) {
                    this.updateStatus('offline');
                } else if (action === 'stop') {
                    this.updateStatus('stopping');
                } else if (action === 'start' || action === 'restart') {
                    this.updateStatus('starting');
                }
            }
        }).catch(() => {
            App.toast('Unable to reach the node.', 'danger');
        });
    }
}

window.ServerConsole = ServerConsole;
