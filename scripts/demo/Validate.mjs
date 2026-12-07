import assert from 'node:assert/strict'
import { randomBytes } from 'node:crypto'
import { spawn } from 'node:child_process'
import { readFile, writeFile, mkdir } from 'node:fs/promises'
import { join } from 'node:path'
import { setTimeout as delay } from 'node:timers/promises'

const [kind, root] = process.argv.slice(2)
const portalMode = ['portal', 'portal-read', 'portal-browser'].includes(kind)
const readOnly = kind === 'portal-read'
assert.ok(portalMode || kind === 'api' || kind === 'browser' || kind === 'e1')
assert.ok(root && process.env.D5_VALIDATION === (readOnly ? 'persistent-read' : 'disposable'))
const web = 'http://127.0.0.1:' + (readOnly ? '5175' : '5176')
const api = 'http://127.0.0.1:' + (readOnly ? '8015' : '8016')
const buffers = []
for await (const part of process.stdin) buffers.push(part)
const packet = JSON.parse(Buffer.concat(buffers).toString().replace(/^\uFEFF/, ''))
const accounts = portalMode ? [packet.admin, ...packet.staff] : packet
assert.equal(accounts.length, portalMode ? 4 : kind === 'e1' ? 3 : 8)
let assertions = 0
function check(value, message) { assert.ok(value, message); assertions++ }

function client() {
  const cookies = new Map()
  return async (path, { method = 'GET', input, status = 200, raw = false } = {}) => {
    const headers = { Origin: web, Referer: web + '/', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
    headers.Cookie = [...cookies].map(([key, value]) => key + '=' + value).join('; ')
    if (cookies.has('XSRF-TOKEN')) headers['X-XSRF-TOKEN'] = decodeURIComponent(cookies.get('XSRF-TOKEN'))
    if (input !== undefined) headers['Content-Type'] = 'application/json'
    const response = await fetch(api + path, { method, headers, body: input === undefined ? undefined : JSON.stringify(input), redirect: 'manual', signal: AbortSignal.timeout(portalMode ? 20000 : 5000) }).catch((error) => { throw new Error(method + ' ' + path + ': ' + error.name, { cause: error }) })
    for (const header of response.headers.getSetCookie()) {
      const pair = header.split(';', 1)[0]
      const equal = pair.indexOf('=')
      cookies.set(pair.slice(0, equal), pair.slice(equal + 1))
    }
    check(response.status === status, method + ' ' + path + ': HTTP ' + response.status + ', esperado ' + status)
    return status === 204 ? null : raw ? response : response.json()
  }
}
async function signIn(account) {
  const request = client()
  await request('/sanctum/csrf-cookie', { status: 204 })
  await request('/api/login', { method: 'POST', input: { email: account.email, password: account.password } })
  const me = (await request('/api/me')).data
  check(me.id && me.email === account.email, 'Identidad D5')
  if (account.permissions) {
    check(me.roles?.length === 0 && JSON.stringify([...me.permissions].sort()) === JSON.stringify([...account.permissions].sort()), 'Permisos efectivos D5.5')
  } else {
    check(me.roles?.length === 1 && me.roles[0] === account.role, 'Rol original D5')
  }
  return request
}
function rut(number) {
  const sum = [...String(number)].reverse().reduce((total, digit, i) => total + Number(digit) * (2 + i % 6), 0)
  const digit = (11 - sum % 11) % 11
  return number + '-' + (digit === 10 ? 'K' : digit)
}

if (kind === 'e1') {
  const [admin, manager, deliverer] = await Promise.all(accounts.map(signIn))
  const toys = await admin('/api/toys')
  check(Array.isArray(toys.data) && toys.data.every((toy) => ['Disponible', 'Sin stock'].includes(toy.status)), 'Catálogo E1')
  for (const route of ['/api/toy-categories', '/api/suppliers', '/api/purchases', '/api/reports/costs']) {
    await admin(route, { status: 404 })
  }
  await admin('/api/registration-rejections')
  await manager('/api/portal/registration-options')
  await manager('/api/toys', { status: 403 })
  const identity = (await deliverer('/api/me')).data
  check(Number.isInteger(identity.delivery_point_id), 'Punto asignado')
  const pending = await deliverer('/api/deliveries/pending')
  check(pending.data.every((entry) => entry.delivery_point.id === identity.delivery_point_id), 'Pendientes de su punto')
  const completed = await deliverer('/api/deliveries')
  check(completed.data.every((entry) => entry.registration.delivery_point.id === identity.delivery_point_id), 'Completadas de su punto')
  await deliverer('/api/users', { status: 403 })
  console.log('E1 HTTP: '+assertions+' comprobaciones')
  process.exit(0)
}
async function portalApi() {
  const [admin, registrar, consultar, integral] = await Promise.all(accounts.map(signIn))
  const [campaign] = (await admin('/api/campaigns')).data.filter((item) => item.status === 'open')
  check(campaign?.id, 'Campaña abierta D5.5')
  await admin('/api/dashboard?campaign_id=' + campaign.id)
  await admin('/api/users')
  await admin('/api/registration-rejections')
  for (const [index, session] of [registrar, consultar, integral].entries()) {
    await session('/api/users', { status: 403 })
    await session('/api/registration-rejections', { status: 403 })
    await session('/api/campaign-registrations', { status: 403 })
    await session('/api/portal/registration-options', { status: index === 1 ? 403 : 200 })
    await session('/api/portal/rejections', { status: index === 2 ? 200 : 403 })
  }
  const lookup = (session, code, status = 200) => session('/api/portal/registration-search', { method: 'POST', status, input: { type: 'code', value: code } })
  await lookup(registrar, accounts[2].code, 403)
  const own = (await lookup(consultar, accounts[2].code)).data
  check(own.length === 1 && own[0].code === accounts[2].code && own[0].status === 'registrado', 'Postulación propia de consulta')
  check((await lookup(consultar, accounts[3].code)).data.length === 0, 'Consulta ajena bloqueada por alcance')
  check((await lookup(integral, accounts[3].code)).data.length === 1, 'Postulación propia integral')
  const logout = (session) => session('/api/logout', { method: 'POST', status: 204 })
  if (readOnly) {
    await Promise.all([admin, registrar, consultar, integral].map(logout))
    console.log('D5.5 persistente: ' + assertions + ' comprobaciones de acceso y consulta.')
    return
  }

  const validationPassword = randomBytes(20).toString('hex') + ' 9A'
  const permissionTest = (await admin('/api/users', { method: 'POST', status: 201, input: {
    name: 'Funcionario ficticio de validación', email: 'd55-validacion@example.test', roles: [], password: validationPassword, password_confirmation: validationPassword,
  } })).data
  await admin('/api/users/' + permissionTest.id + '/registration-permissions', { method: 'PUT',
    input: { permissions: ['campaign_registrations.create'] } })
  const register = async (session, number) => {
    const options = await session('/api/portal/registration-options')
    const point = options.points[0]
    return (await session('/api/portal/registrations', { method: 'POST', status: 201, input: {
      campaign_id: campaign.id, delivery_point_id: point.id,
      child: { first_name: 'Beneficiaria sintética ' + number, last_name: 'Validación D55',
        birth_date: (Number(campaign.starts_on.slice(0, 4)) - 7) + '-01-05', sector_id: point.sector_id, rut: rut(number) },
      guardian: { first_name: 'Apoderado sintético', last_name: 'Validación D55', rut: rut(number + 100) },
      relationship: 'apoderado', is_primary: true, authorized_to_collect: false,
    } })).data.code
  }
  check(await register(registrar, 95000201), 'Registro sin permiso de consulta')
  const code = await register(integral, 95000202)
  for (const [current, decision] of [[accounts[3].code, 'aprobada'], [code, 'denegada']]) {
    const statusBefore = (await lookup(integral, current)).data[0].status
    await integral('/api/portal/rejections/lookup', { method: 'POST', input: { code: current } })
    const body = { code: current, reason: 'Motivo sintético de validación D5.5' }
    await integral('/api/portal/rejections', { method: 'POST', status: 201, input: body })
    await integral('/api/portal/rejections', { method: 'POST', status: 409, input: body })
    const queue = (await admin('/api/registration-rejections')).data
    const entry = queue.find((item) => item.code === current)
    check(entry?.id, 'Solicitud en cola del administrador')
    await admin('/api/registration-rejections/' + entry.id + '/decision', { method: 'POST',
      input: { decision, justification: 'Decisión sintética de validación D5.5' } })
    const following = (await lookup(integral, current)).data[0]
    check(following.rejection_status === decision && following.status === statusBefore, 'Resolución sin cambio de inscripción')
    check((await integral('/api/portal/rejections')).data.some((item) => item.code === current && item.status === decision), 'Resultado visible para el titular')
  }
  const actorId = (await integral('/api/me')).data.id
  await admin('/api/users/' + actorId + '/registration-permissions', { method: 'PUT',
    input: { permissions: ['campaign_registrations.view'] } })
  await integral('/api/portal/rejections', { status: 401 })
  await Promise.all([admin, registrar, consultar].map(logout))
  console.log('D5.5 desechable: ' + assertions + ' comprobaciones de cuentas, registro, consulta, rechazo y revocación.')
}

if (kind === 'portal' || readOnly) {
  await portalApi()
} else if (kind === 'api') {
  const matrix = [[200,200,200], [200,200,200], [200,403,200], [200,403,200], [403,403,200], [403,403,200], [403,403,403], [403,403,403]]
  let request
  for (const [i, account] of accounts.entries()) {
    const session = await signIn(account)
    if (i === 0) request = session
    else await session('/api/logout', { method: 'POST', status: 204 })
    if (i !== 0) continue
    for (const [j, path] of ['/api/users','/api/roles','/api/inventory/balances'].entries()) await session(path, {status: matrix[i][j]})
  }
  for (const [i, account] of accounts.entries()) {
    if (i === 0) continue
    const session = await signIn(account)
    for (const [j, path] of ['/api/users','/api/roles','/api/inventory/balances'].entries()) await session(path, {status: matrix[i][j]})
  }
  const campaign = (await request('/api/campaigns')).data.find(c => c.status === 'open')
  const point = (await request('/api/delivery-points')).data.find(p => p.is_active)
  check(campaign?.id && campaign.starts_on && point?.id && point.sector_id, 'Campaña abierta y punto operativo')
  const dash = await request('/api/dashboard?campaign_id=' + campaign.id)
  check(dash.data, 'Dashboard inicial')
  const birthYear = Number(campaign.starts_on.slice(0,4)) - 6
  const fixedRut = rut(95000001)
  const registration = (await request('/api/campaign-registrations', {method:'POST',status:201,input:{
    campaign_id:campaign.id, delivery_point_id:point.id,
    child:{first_name:'Beneficiaria del recorrido',last_name:'Ficticia D5',birth_date:birthYear + '-01-05',sector_id:point.sector_id,rut:rut(95000002)},
    guardian:{first_name:'Apoderada del recorrido',last_name:'Ficticia D5',rut:fixedRut},
    relationship:'apoderado',is_primary:true,authorized_to_collect:true,
  }})).data
  check(registration.child.guardians.length === 1 && registration.code, 'Ficha, vínculo e inscripción')
  const balances = await request('/api/campaign-registrations/' + registration.id + '/assignment-options')
  const option = balances.data[0]
  check(option?.toy_id, 'Opción compatible')
  const getBalance = async () => (await request('/api/inventory/balances?toy_id='+option.toy_id+'&delivery_point_id='+point.id)).data[0]
  const before = await getBalance()
  await request('/api/campaign-registrations/'+registration.id+'/assignments',{method:'POST',status:201,input:{toy_id:option.toy_id,delivery_point_id:point.id}})
  const reserved=await getBalance()
  check(reserved.on_hand_quantity===before.on_hand_quantity && reserved.reserved_quantity===before.reserved_quantity+1 &&
    reserved.available_quantity===before.available_quantity-1,'Reserva sin cambiar stock físico')
  const delivery=(await request('/api/campaign-registrations/'+registration.id+'/deliveries',{method:'POST',status:201,input:{
    recipient_type:'apoderado',recipient_id:registration.child.guardians[0].id,recipient_rut:fixedRut,
  }})).data
  const receipt=await request('/api/deliveries/'+delivery.delivery_id+'/receipt')
  check(receipt.data,'Comprobante disponible')
  const after=await getBalance()
  check(after.on_hand_quantity===before.on_hand_quantity-1 && after.reserved_quantity===before.reserved_quantity &&
    after.available_quantity===reserved.available_quantity,'Entrega descuenta la unidad reservada')
  check((await request('/api/dashboard?campaign_id=' + campaign.id)).data,'Estadísticas después de la entrega')
  for(const format of ['csv','xlsx']){
    const response=await request('/api/reports/registrations/export',{method:'POST',raw:true,input:{format,campaign_id:campaign.id}})
    const bytes=Buffer.from(await response.arrayBuffer())
    check(bytes.length>100 && (format==='csv'?response.headers.get('content-type').includes('csv'):bytes.subarray(0,2).toString()==='PK'),'Exportación '+format)
    await writeFile(join(root,'d5-registrations.'+format),bytes)
  }
  await writeFile(join(root,'result.json'),JSON.stringify({purchase:1,receipt:delivery.delivery_id}))
  console.log('Recorrido HTTP y permisos de ocho cuentas: '+assertions+' comprobaciones.')
} else {
  const chrome=join(process.env.ProgramFiles,'Google','Chrome','Application','chrome.exe')
  const profile=join(root,kind==='portal-browser'?'chrome-portal':'chrome')
  await mkdir(profile,{recursive:true})
  const env=Object.fromEntries(Object.entries(process.env).filter(([key])=>!/^(DB_|PG|APP_KEY|PERSONAL_DATA_|DELIVERY_AUTHORIZATION_)/i.test(key)))
  const processChrome=spawn(chrome,['--headless=new','--disable-background-networking','--disable-component-update','--disable-sync','--no-first-run',
    '--no-proxy-server','--host-resolver-rules=EXCLUDE 127.0.0.1, MAP * ~NOTFOUND','--remote-debugging-address=127.0.0.1','--remote-debugging-port=0',
    '--user-data-dir='+profile,'about:blank'],{stdio:'ignore',windowsHide:true,env})
  let socket
  const pending=new Map()
  let id=0
  const exceptions=[]
  const errors=[]
  const requests=new Map()
  const failures=[]
  async function until(action,label) {
    for(let i=0;i<100;i++) { if(await action())return; await delay(100) }
    throw new Error(label)
  }
  try {
    let port
    await until(async()=>{try{port=(await readFile(join(profile,'DevToolsActivePort'),'utf8')).split('\n')[0];return !!port}catch{return false}},'Chrome sin CDP')
    const targets=await (await fetch('http://127.0.0.1:'+port+'/json/list')).json()
    socket=new WebSocket(targets.find(t=>t.type==='page').webSocketDebuggerUrl)
    await new Promise((resolve,reject)=>{socket.addEventListener('open',resolve,{once:true});socket.addEventListener('error',reject,{once:true})})
    socket.addEventListener('message',({data})=>{
      const m=JSON.parse(data)
      if(m.id&&pending.has(m.id)){pending.get(m.id)(m);pending.delete(m.id)}
      if(m.method==='Runtime.exceptionThrown')exceptions.push(1)
      if(m.method==='Runtime.consoleAPICalled'&&m.params.type==='error') errors.push(m.params.args.map(x=>x.value).join(' ').slice(0,110))
      if(m.method==='Log.entryAdded'&&m.params.entry.level==='error'&&m.params.entry.source!=='network') errors.push(m.params.entry.source)
      if(m.method==='Network.requestWillBeSent')requests.set(m.params.requestId,m.params.request.url)
      if(m.method==='Network.responseReceived'&&m.params.response.status>=400){
        const {status,url}=m.params.response
        if(!(status===401&&url===api+'/api/me'))failures.push(status+' '+new URL(url).pathname)
      }
      if(m.method==='Network.loadingFailed'&&!m.params.canceled&&requests.get(m.params.requestId)?.startsWith(api)) failures.push(m.params.errorText)
    })
    const send=(method,params={})=>new Promise((resolve,reject)=>{
      const key=++id
      pending.set(key,m=>m.error?reject(new Error(m.error.message)):resolve(m.result))
      socket.send(JSON.stringify({id:key,method,params}))
    })
    const evaluate=async (fn,...args)=>{
      const expression='('+fn.toString()+')('+args.map(x=>JSON.stringify(x)).join(',')+')'
      const result=await send('Runtime.evaluate',{expression,returnByValue:true})
      if(result.exceptionDetails)throw new Error('Falló una lectura visual del navegador')
      return result.result.value
    }
    const screen=async (name)=>{
      const result=await send('Page.captureScreenshot',{format:'png'})
      await writeFile(join(root,name+'.png'),Buffer.from(result.data,'base64'))
    }
    await send('Page.enable')
    await send('Runtime.enable')
    await send('Network.enable')
    await send('Log.enable')
    if(kind==='portal-browser'){
      const links=[['/portal/nueva'],['/portal/consulta'],['/portal/consulta','/portal/nueva','/portal/rechazo']]
      for(const [index, account] of accounts.slice(1).entries()){
        await send('Network.clearBrowserCookies')
        await send('Page.navigate',{url:web+'/login?demo='+index})
        await until(()=>evaluate(()=>!!document.querySelector('#password')),'Login de funcionario ausente')
        await evaluate((a,b)=>{
          const setter=Object.getOwnPropertyDescriptor(HTMLInputElement.prototype,'value').set
          for(const [id,value] of [['#email',a],['#password',b]]){
            const field=document.querySelector(id);setter.call(field,value);field.dispatchEvent(new Event('input',{bubbles:true}))
          }
          document.querySelector('button[type=submit]').click()
        },account.email,account.password)
        await until(()=>evaluate(()=>!!document.querySelector('header a[href="/"]')&&location.pathname==='/'),'Inicio de funcionario ausente')
        for(const [width,height,label] of [[1440,1000,'escritorio'],[390,844,'movil']]){
          await send('Emulation.setDeviceMetricsOverride',{width,height,mobile:width<500,deviceScaleFactor:1})
          const result=await evaluate(()=>({
            links:[...document.querySelectorAll('main a[href^="/portal/"]')].map((link)=>link.getAttribute('href')).sort(),
            sidebar:!!document.querySelector('.app-sidebar'),
            fits:document.documentElement.scrollWidth<=innerWidth,
          }))
          check(!result.sidebar && result.fits && JSON.stringify(result.links)===JSON.stringify(links[index]),'Interfaz y acciones D5.5 '+label)
          await screen('funcionario-'+(index+1)+'-'+label)
        }
        await send('Page.navigate',{url:web+'/admin/users'})
        await until(()=>evaluate(()=>!!document.querySelector('.alert-warning')&&!document.querySelector('.app-sidebar')),'Ruta administrativa expuesta')
        await send('Page.navigate',{url:web+'/'})
        await until(()=>evaluate(()=>location.pathname==='/'&&!!document.querySelector('header .navbar-brand')),'Regreso al inicio de funcionario falló')
        await evaluate(()=>[...document.querySelectorAll('header button')].find((button)=>button.textContent.includes('Cerrar sesión')).click())
        await until(()=>evaluate(()=>location.pathname==='/login'),'Cierre de sesión de funcionario falló')
      }
      check(exceptions.length===0&&errors.length===0&&failures.length===0,'Errores de navegación D5.5: '+failures.join(', '))
      console.log('Chrome D5.5: tres funcionarios en escritorio y móvil; '+assertions+' comprobaciones.')
      await send('Browser.close').catch(()=>{})
      process.exitCode=0
    }else{
    const data=JSON.parse(await readFile(join(root,'result.json'),'utf8'))
    const pages=[
      ...(process.env.D55_PORTAL_VALIDATION==='1' ? [['/admin/solicitudes-rechazo','Solicitudes de rechazo']] : []),
      ['/', 'Hola'], ['/dashboard','Dashboard'], ['/admin/users','Usuarios'], ['/admin/roles','Roles'], ['/admin/audit','Actividad administrativa'],
      ['/campaigns','Campañas'], ['/locations','Sectores y puntos'], ['/registrations','Inscripciones'], ['/toy-categories','Categorías'],
      ['/toys','Catálogo'], ['/inventory','Inventario'], ['/inventory/alerts','Alertas'], ['/suppliers','Proveedores'],
      ['/purchases','Compras'], ['/purchases/'+data.purchase,'D5-OC-'], ['/purchase-costs','Costos'],
      ['/toy-assignments','Asignación'], ['/delivery-authorizations','Autorizaciones'], ['/deliveries','Entregas'],
      ['/delivery-history','Historial'], ['/delivery-receipts/'+data.receipt,'Comprobante'], ['/statistics','Estadísticas'], ['/reports','Reportes'],
    ]
    for(const [width,height,label] of [[1440,1000,'desktop'],[390,844,'mobile']]){
      await send('Emulation.setDeviceMetricsOverride',{width,height,mobile:width<500,deviceScaleFactor:1})
      if(label==='desktop'){
        await send('Page.navigate',{url:web+'/login'})
        await until(()=>evaluate(()=>Boolean(document.querySelector('#password'))),'Login ausente')
        await screen('login-desktop')
        const {email,password}=accounts[0]
        await evaluate((a,b)=>{
          const setter=Object.getOwnPropertyDescriptor(HTMLInputElement.prototype,'value').set
          for(const [id,value] of [['#email',a],['#password',b]]){
            const field=document.querySelector(id);setter.call(field,value);field.dispatchEvent(new Event('input',{bubbles:true}))
          }
          document.querySelector('button[type=submit]').click()
        },email,password)
        await until(()=>evaluate(()=>Boolean(document.querySelector('header'))),'Autenticación visual fallida')
      }
      for(const [path,heading] of pages){
        await send('Page.navigate',{url:web+path})
        await until(()=>evaluate((expected,route)=>location.pathname===route&&document.querySelector('h1')?.textContent.includes(expected),heading,path),'Vista ausente: '+label+' '+path)
        await delay(220)
        check(await evaluate(()=>!document.querySelector('main .alert-danger')),label+' '+path+' mostró un error')
        if(['/dashboard','/admin/users','/registrations','/reports','/purchases/'+data.purchase,'/delivery-receipts/'+data.receipt].includes(path)){
          await screen(label+'-'+path.slice(1).replaceAll('/','-'))
        }
      }
    }
    check(exceptions.length===0,'Excepciones JavaScript: '+exceptions.length)
    check(errors.length===0,'Errores de consola: '+errors.join(', '))
    check(failures.length===0,'Solicitudes fallidas: '+failures.join(', '))
    console.log('Chrome: '+pages.length+' vistas en 1440×1000 y 390×844; '+assertions+' comprobaciones.')
    await send('Browser.close').catch(()=>{})
    }
  } finally {
    socket?.close()
    if(processChrome.exitCode===null) processChrome.kill()
  }
}
