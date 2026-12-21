var app = require('express')();
var crypto = require('crypto');

var livepollpassword = process.env.LIVEPOLL_PASSWORD ?? '3M=N&X4zcucJRZ38WdbsPt+X%-x=RT7-';
var useInsecureHttp = 'false' === process.env?.LIVEPOLL_USE_INSECURE_HTTP;
//const useInsecureHttp = process.env?.LIVEPOLL_USE_INSECURE_HTTP === 'true';

var server = getServer(app, useInsecureHttp);
server.listen(3000);
var { Server } = require('socket.io');
var io = new Server(server, { cors: {origin: "*"}});

app.get('/ping', function(req,res) {
  res.send('pong');
});

app.get('/qscored', function(req, res){
  var aid = req.query.aid.toString();
  var qn = req.query.qn.toString();
  var userid = req.query.user.toString();
  var score = req.query.score.toString();
  var now = req.query.now.toString();
  var la = req.query.la.toString();
  var sig = req.query.sig;
  
	  var tocheck = aid+qn+userid+score+la+livepollpassword+now;
	  if (sha1(tocheck)!=sig && sha256(tocheck)!=sig) {
	  res.send('signature error');
  	  console.log("signature error on qscored");
  	  return;
  }

  io.to(aid+"-teachers").emit("livepoll qans", {user:userid, score:score, ans:la}); 
  res.send('success');
});

app.get('/startq', function(req, res) {
  var aid = req.query.aid.toString();
  var qn = req.query.qn.toString();
  var seed = req.query.seed.toString();
  var startt = req.query.startt.toString();
  var now = req.query.now.toString();
  var sig = req.query.sig;

  var tocheck = aid+qn+seed+livepollpassword+now;
  if (sha1(tocheck)!=sig && sha256(tocheck)!=sig) {
	  res.send('signature error:' + tocheck+":"+sha1(tocheck)+":"+sig);
  	  console.log("signature error on startq");
  	  return;
  }
  
  io.to(aid+"-students").emit("livepoll show", {action: "showq", qn: qn, seed: seed, startt:startt});
  res.send('success');
});

app.get('/stopq', function(req, res) {

  var aid = req.query.aid.toString();
  var qn = req.query.qn.toString();
  var newstate = req.query.newstate.toString();
  var now = req.query.now.toString();
  var sig = req.query.sig;

	 var tocheck = aid+qn+newstate+livepollpassword+now;
	if (sha1(tocheck)!=sig && sha256(tocheck)!=sig) {
	  res.send('signature failure');
  	  console.log("signature error on stopq");
  	  return;
  }
  
  io.to(aid+"-students").emit("livepoll show", {action: newstate, qn: qn});
  res.send('success');
});

io.on('connection', function(socket){
  var room = socket.handshake.query.room.toString();
  var now = socket.handshake.query.now.toString();
  var sig = socket.handshake.query.sig;

  var tocheck = room+livepollpassword+now;
	if (sha1(tocheck)!=sig && sha256(tocheck)!=sig) {
  	  console.log("signature error on connect");
  	  return;
  }
  
  socket.join(room);

  var roompts = room.split(/-/);
  var aid = roompts[0];
  updateUserCount(aid);

  socket.on('disconnect', function(){
    //console.log('user disconnected');
    updateUserCount(aid);
  });  

});

function getServer(app, useInsecureHttp) {
  return useInsecureHttp ? _getInsecureServer(app) : _getSecureServer(app);
}

function _getInsecureServer(app) {
  var http = require('http');
  var server = http.createServer(app);
  return server;
}

function _getSecureServer(app) {
  var https = require('https');
  var fs = require('fs');
	
  var options = {
cert: fs.readFileSync('/etc/pki/tls/certs/localhost.crt'),
key: fs.readFileSync('/etc/pki/tls/private/localhost.key')
///ca: fs.readFileSync('/etc/pki/tls/certs/letsencrypt.crt'),
//dhparam: fs.readFileSync('/etc/pki/tls/certs/dh-strong.pem')
 //requestCert: false,
 //rejectUnauthorized: false
  };
  var server = https.createServer(options, app);
  return server;
}

function updateUserCount(aid) {
  var sturoom = io.sockets.adapter.rooms.get(aid+"-students");
if (sturoom) {
    var usrcnt = sturoom.size;
  } else {
    var usrcnt = 0;
  }
 var teachroom = io.sockets.adapter.rooms.get(aid+"-teachers");
 if (teachroom) {
    var teachcnt = teachroom.size;
  } else {
    var teachcnt = 0;
  }
  io.to(aid+"-teachers").emit("livepoll usercount", {teachcnt: teachcnt, cnt:usrcnt});
  io.to(aid+"-students").emit("livepoll usercount", {teachcnt: teachcnt, cnt:usrcnt});
}

function sha1(data) {
	var generator = crypto.createHash('sha1');
	generator.update(data);
	return generator.digest('base64');
}

function sha256(data) {
	var generator = crypto.createHash('sha256');
	generator.update(data);
	return generator.digest('base64');
}

//http.listen(3000, function(){
//  console.log('listening on *:3000');
//});
