// # untuk mengambil nilai acak
'use strict';

// mengambil satu item secara acak dari array
function pick(arr) {
    return arr[Math.floor(Math.random() * arr.length)];
}

module.exports = { pick };