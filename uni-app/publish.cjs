const fs = require('fs')
const { spawn } = require('child_process');
const path = require('path');

const main = () => {
    const params = process.argv.slice(2) || []
    const port = params[0] || ''
    const mode = params[1] || ''

    switch (port) {
        case 'h5':
            publish()
            break;
        case 'mp-weixin':
            if (mode == 'build') {
                handleWeappAddonComponents(mode)
                handleWeappLanguage(mode)
                handleProjectConfig(mode)
                verifyWeappBundle(mode)
            } else if (mode == 'dev') {
                listenWeappRunDev()
            }
            break;
    }
}

const publish = () => {
    const src = './dist/build/h5'
    const dest = '../niucloud/public/wap'

    solve()

    // Allow artifact-only builds without overwriting the checked-in web release.
    if (process.env.NIU_SKIP_WEB_COPY === '1') return

    // 目标目录不存在停止复制
    try {
        const dir = fs.readdirSync(dest)
    } catch (e) {
        return
    }

    // 删除目标目录下文件
    fs.rm(dest, { recursive: true }, err => {
        if(err) {
            console.log(err)
            return
        }

        fs.cp(src, dest, { recursive: true }, (err) => {
            if (err) {
                console.error(err)
            }
        })
    })
}

const solve = () => {
    const src = './dist/build/h5/assets'
    const filemaps = fs.readdirSync(src)

    filemaps.forEach(file => {
        if (/^(index-)(\w{8})(.js)$/.test(file)) {
            const path = `${src}/${file}`
            let content = fs.readFileSync(path, 'utf-8')
            const first = 'const match = location.href.match(/\\/wap\\/(\\d*)\\//);'

            if (content.indexOf(first) == -1) {
                content = first + content
                const replace = 'router:{mode:"history",base: match ? `/wap/${match[1]}/` : "/wap/",assets:"assets",routerBase: match ? `/wap/${match[1]}/` : "/wap/"},darkmode'
                content = content.replace(/router:{(.*?)},darkmode/s, replace)
                fs.writeFileSync(path, content, 'utf8')
            }
        }
    })
}

const handleWeappAddonComponents = (mode) => {
    const src = `./dist/${mode}/mp-weixin/addon/components/diy/group/index.json`
    try {
        const data = JSON.parse(fs.readFileSync(src, 'utf8'));
        data.componentPlaceholder = {};

        Object.keys(data.usingComponents).map(key => {
            data.componentPlaceholder[key] = "view";
        })
        fs.writeFileSync(src, JSON.stringify(data))
    } catch (err) {
    }
}

const handleWeappLanguage = (mode) => {
    const src = `./dist/${mode}/mp-weixin/locale/language.js`

    try {
        let content = fs.readFileSync(src, 'utf8');
        content = content.replace(/Promise\.resolve\(require\(("[^"]+")\)\)/g, 'require.async($1)')
        fs.writeFileSync(src, content)
    } catch (err) {
        console.log(err)
    }
}

const handleProjectConfig = (mode) => {
    const src = `./dist/${mode}/mp-weixin/project.config.json`

    try {
        let content = fs.readFileSync(src, 'utf8');
        const config = JSON.parse(content)
        config.setting.minifyWXML = false
        fs.writeFileSync(src, JSON.stringify(config))
    } catch (err) {
        console.log(err)
    }
}

const verifyWeappBundle = (mode) => {
    const requestPath = `./dist/${mode}/mp-weixin/utils/request.js`
    if (!fs.existsSync(requestPath)) {
        console.error(`[publish] Missing ${requestPath}`)
        process.exit(1)
    }
    const content = fs.readFileSync(requestPath, 'utf8')
    if (!/https:\/\/[^"']+\/api\//.test(content)) {
        console.error('[publish] Compiled mp-weixin utils/request.js is missing an https API base URL (VITE_APP_BASE_URL). Aborting to prevent white-screen build.')
        process.exit(1)
    }
    if (!/getSiteId\(["']\d+["']\)/.test(content)) {
        console.error('[publish] Compiled mp-weixin utils/request.js is missing a numeric site ID (VITE_SITE_ID). Aborting to prevent white-screen build.')
        process.exit(1)
    }
    console.log('[publish] Verified mp-weixin utils/request.js contains production API base URL and site ID.')

    // Guard against WeChat Mini Program startup white screen: main-package JS files
    // must never synchronously require() a module inside a subpackage.
    const distRoot = path.resolve(`./dist/${mode}/mp-weixin`)
    const appJsonPath = path.join(distRoot, 'app.json')
    if (fs.existsSync(appJsonPath)) {
        const appJson = JSON.parse(fs.readFileSync(appJsonPath, 'utf8'))
        const subRoots = (appJson.subPackages || appJson.subpackages || [])
            .map((s) => String(s.root || '').replace(/^\/+|\/+$/g, ''))
            .filter(Boolean)
        const violations = []
        const walk = (dir) => {
            for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
                const full = path.join(dir, entry.name)
                const rel = path.relative(distRoot, full).replace(/\\/g, '/')
                if (entry.isDirectory()) {
                    if (subRoots.some((r) => rel === r || rel.startsWith(r + '/'))) continue
                    walk(full)
                } else if (entry.isFile() && entry.name.endsWith('.js')) {
                    const src = fs.readFileSync(full, 'utf8')
                    const re = /\brequire\(\s*["']([^"']+)["']\s*\)/g
                    let m
                    while ((m = re.exec(src)) !== null) {
                        const target = m[1]
                        if (!target.startsWith('.')) continue
                        const resolved = path.relative(distRoot, path.resolve(path.dirname(full), target)).replace(/\\/g, '/')
                        if (subRoots.some((r) => resolved === r || resolved.startsWith(r + '/'))) {
                            violations.push(`${rel} -> require("${target}") [subpackage ${resolved}]`)
                        }
                    }
                }
            }
        }
        walk(distRoot)
        if (violations.length) {
            console.error('[publish] FATAL: Main package synchronously requires subpackage module(s) — causes instant white screen in WeChat Mini Program:')
            for (const v of violations) console.error('  - ' + v)
            process.exit(1)
        }
        console.log(`[publish] Verified zero main-package -> subpackage sync requires across ${subRoots.length} subpackages.`)
    }
}

const listenWeappRunDev = () => {
    const devProcess = spawn('npm', ['run', 'dev:niu-mp-weixin'], {
        stdio: ['pipe', 'pipe', 'pipe'],
        shell: true
    });

    let serverReady = false;

    // 监听 stdout 输出
    devProcess.stdout.on('data', (data) => {
        const message = data.toString();
        console.log(message)
        if (!serverReady && message.includes('DONE  Build complete')) {
            serverReady = true;
            handleWeappAddonComponents('dev')
            handleWeappLanguage('dev')
            handleProjectConfig('dev')
        }
    });

    // 监听 stderr 输出，用于捕获错误信息
    devProcess.stderr.on('data', (data) => {
        console.error(data.toString());
    });

    // 监听子进程退出事件
    devProcess.on('close', (code) => {
        if (code !== 0) { // 如果退出码不是0，则认为发生了错误
            console.error(`Child process exited with code ${code}`);
        } else {
            console.log('Child process exited successfully.');
        }
    });
}

main()
