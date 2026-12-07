
import assert from 'node:assert/strict'
import { spawn } from 'node:child_process'
import { mkdir, readFile, writeFile } from 'node:fs/promises'
import { join } from 'node:path'
import { setTimeout as wait } from 'node:timers/promises'
const dir = process.argv[2]
const web = 'http://127.0.0.1:5189'
const chrome = join(process.env.ProgramFiles, 'Google', 'Chrome', 'Application', 'chrome.exe')
const accounts = JSON.parse(await readFile(join(dir, 'accounts.json'), 'utf8'))
const shots = join(dir, 'screenshots')
await mkdir(shots)
const child = spawn(chrome, ['--headless=new', '--disable-background-networking', '--disable-component-update', '--disable-sync', '--no-first-run', '--no-default-browser-check', '--remote-debugging-port=0', '--user-data-dir=' + join(dir, 'chrome'), 'about:blank'], { windowsHide: true, stdio: 'ignore' })
let ws
const until = async (condition, label) => {
  for (let i=0; i<90; i++) {
    try { const value = await condition(); if (value) return value } catch {}
    await wait(250)
  }
  throw new Error(label)
}
try {
  const state = await until(() => readFile(join(dir,'chrome','DevToolsActivePort'),'utf8'), 'Chrome did not start')
  const targets = await fetch('http://127.0.0.1:' + parseInt(state) + '/json/list').then(r => r.json())
  ws = new WebSocket(targets.find(t=>t.type==='page').webSocketDebuggerUrl)
  await new Promise((resolve,reject) => { ws.addEventListener('open',resolve,{once:true}); ws.addEventListener('error',reject,{once:true}) })
  let next = 0
  const pending = new Map()
  ws.addEventListener('message',e => {
    const packet=JSON.parse(e.data)
    if (!pending.has(packet.id)) return
    const resolve=pending.get(packet.id)
    pending.delete(packet.id)
    resolve(packet.result)
  })
  const send = (method, params={}) => new Promise(resolve => {
    const id=++next
    pending.set(id,resolve)
    ws.send(JSON.stringify({id,method,params}))
  })
  const evaluate = async (fn,...args) => {
    const result=await send('Runtime.evaluate',{expression:'('+fn+')(...'+JSON.stringify(args)+')',returnByValue:true})
    return result?.result?.value
  }
  const navigate = path => send('Page.navigate',{url:web+path})
  const click = label => evaluate(text=>[...document.querySelectorAll('button,a')].find(el=>el.textContent.trim()===text)?.click(),label)
  await send('Page.enable')
  for (const [index, account] of accounts.entries()) {
    await send('Network.clearBrowserCookies')
    await send('Emulation.setDeviceMetricsOverride',{width:[1366,768,390][index],height:900,deviceScaleFactor:1,mobile:false})
    await navigate('/login')
    await until(()=>evaluate(()=>!!document.querySelector('#password')), 'Missing login '+account.role)
    await evaluate((email,password)=>{
      const setter=Object.getOwnPropertyDescriptor(HTMLInputElement.prototype,'value').set
      for (const [selector,value] of [['#email',email],['#password',password]]) {
        const input=document.querySelector(selector)
        setter.call(input,value)
        input.dispatchEvent(new Event('input',{bubbles:true}))
      }
      document.querySelector('form').requestSubmit()
    },account.email,account.password)
    await until(()=>evaluate(()=>location.pathname==='/' && !!document.querySelector('header')), 'Login failed '+account.role)
    if (index===0) {
      await navigate('/toys')
      await until(()=>evaluate(()=>document.querySelector('h1')?.textContent==='Abastecimiento'), 'Missing stock page')
      await until(()=>evaluate(()=>[...document.querySelectorAll('button')].some(el=>el.textContent.trim()==='Agregar juguete')), 'Missing add button')
      await click('Agregar juguete')
      await until(()=>evaluate(()=>!!document.querySelector('[name="quantity"]')), 'Missing stock form')
      assert.deepEqual(await evaluate(()=>[...document.querySelectorAll('form input')].map(input=>input.name)), ['name','sku','quantity'])
      await evaluate(()=>{
        for (const [name,value] of [['name','Juguete sintético E1'],['sku','E1-CHROME-2'],['quantity','3']]) document.querySelector('[name="'+name+'"]').value=value
        document.querySelector('form').requestSubmit()
      })
      await until(()=>evaluate(()=>document.body.innerText.includes('Juguete agregado correctamente al stock.')&&document.body.innerText.includes('E1-CHROME-2')), 'No confirmed stock receipt')
    } else if (index===1) {
      await until(()=>evaluate(()=>[...document.querySelectorAll('main a')].filter(a=>/\/portal\/(nueva|consulta|rechazo)$/.test(a.pathname)).length===3), 'Missing manager actions')
    } else {
      await until(()=>evaluate(()=>document.body.innerText.includes('Entregas pendientes')&&document.body.innerText.includes('Entregas completadas')), 'Missing scoped delivery actions')
      assert.equal(await evaluate(()=>!!document.querySelector('#pending-point')), false)
      await click('Entregas completadas')
      await until(()=>evaluate(()=>document.querySelector('h1')?.textContent==='Entregas completadas'), 'Missing completed deliveries')
    }
    const screenshot=await send('Page.captureScreenshot',{format:'png'})
    await writeFile(join(shots, ['administrador-escritorio','encargado-tablet','entregador-movil'][index]+'.png'),Buffer.from(screenshot.data,'base64'))
    console.log('Chrome verified '+account.role)
  }
} finally {
  ws?.close()
  child.kill()
}
