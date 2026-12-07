const path = require('path');
require('dotenv').config({
    path: path.resolve(__dirname, '.env'),
    override: true
});
const mysql = require('mysql2/promise');

const db = mysql.createPool({
    host: (process.env.DB_HOST || '127.0.0.1').trim(),
    port: Number(process.env.DB_PORT) || 4000,
    user: process.env.DB_USERNAME || 'root',
    password: process.env.DB_PASSWORD || '',
    database: process.env.DB_DATABASE || 'test',
    ssl: {
        minVersion: 'TLSv1.2',
        rejectUnauthorized: true
    },
    waitForConnections: true,
    connectionLimit: 10,
});

module.exports = db;