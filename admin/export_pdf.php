<?php
require_once __DIR__ . '/auth_check.php';
session_start();
include "../config/database.php";
require "../assets/fpdf/fpdf.php";

if ($_SESSION['role'] != 'admin') {
    header("Location: ../auth/login.php");
    exit;
}

$data = mysqli_query($conn, "
    SELECT 
        t.transaction_date,
        t.type,
        t.amount,
        t.description,
        u.name AS nama_user
    FROM transactions t
    JOIN users u ON t.user_id = u.id
    ORDER BY t.transaction_date DESC
");

$pdf = new FPDF('L','mm','A4');
$pdf->AddPage();

$pdf->SetFont('Arial','B',14);
$pdf->Cell(0,10,'LAPORAN TRANSAKSI SISTEM',0,1,'C');

$pdf->Ln(3);
$pdf->SetFont('Arial','',10);
$pdf->Cell(0,8,'Dicetak oleh Admin',0,1);
$pdf->Ln(3);

/* HEADER TABLE */
$pdf->SetFont('Arial','B',10);
$pdf->Cell(45,8,'Nama User',1);
$pdf->Cell(35,8,'Tanggal',1);
$pdf->Cell(35,8,'Jenis',1);
$pdf->Cell(40,8,'Nominal',1);
$pdf->Cell(0,8,'Keterangan',1,1);

/* DATA */
$pdf->SetFont('Arial','',10);
while ($t = mysqli_fetch_assoc($data)) {
    $pdf->Cell(45,8,$t['nama_user'],1);
    $pdf->Cell(35,8,$t['transaction_date'],1);
    $pdf->Cell(35,8,ucfirst($t['type']),1);
    $pdf->Cell(40,8,'Rp '.number_format($t['amount']),1);
    $pdf->Cell(0,8,$t['description'],1,1);
}

$pdf->Output();
