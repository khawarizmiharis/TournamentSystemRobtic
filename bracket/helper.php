<?php
/**
 * helper.php
 * Fungsi umum sistem Bracket Tournament
 */

function getKategoriConfig($kategori)
{
    $map = [
        'Sumo 1 Kg' => ['table'=>'sumo_1kg','mode'=>'group_knockout'],
        'Sumo Basic' => ['table'=>'sumo_basic','mode'=>'group'],
        'Robot Soccer Junior' => ['table'=>'robot_soccer_junior','mode'=>'knockout'],
        'Robot Soccer Senior' => ['table'=>'robot_soccer_open_senior','mode'=>'knockout'],
    ];
    return $map[$kategori] ?? null;
}

function getPeserta(mysqli $conn, string $table): array
{
    $data=[];
    $q=$conn->query("SELECT * FROM {$table} ORDER BY id ASC");
    while($r=$q->fetch_assoc()){
        $data[]=$r;
    }
    return $data;
}

function shufflePeserta(array $peserta): array
{
    shuffle($peserta);
    return $peserta;
}

function generateGroup(array $peserta,int $jumlahGroup=4): array
{
    $groups=[];
    for($i=0;$i<$jumlahGroup;$i++){
        $groups[chr(65+$i)]=[];
    }

    $i=0;
    foreach($peserta as $p){
        $key=array_keys($groups)[$i % $jumlahGroup];
        $groups[$key][]=$p;
        $i++;
    }

    return $groups;
}

function generateRoundRobin(array $group): array
{
    $match=[];

    $n=count($group);

    for($i=0;$i<$n;$i++){
        for($j=$i+1;$j<$n;$j++){
            $match[]=[
                'team1'=>$group[$i],
                'team2'=>$group[$j],
                'score1'=>0,
                'score2'=>0,
                'winner'=>null
            ];
        }
    }

    return $match;
}

function generateKnockout(array $peserta): array
{
    $match=[];

    for($i=0;$i<count($peserta);$i+=2){

        $match[]=[
            'team1'=>$peserta[$i] ?? null,
            'team2'=>$peserta[$i+1] ?? null,
            'score1'=>0,
            'score2'=>0,
            'winner'=>null
        ];
    }

    return $match;
}

function autoBye(array &$match): void
{
    foreach($match as &$m){
        if($m['team1'] && !$m['team2']){
            $m['winner']=$m['team1'];
        }
    }
}

function updateScore(array &$match,int $index,int $s1,int $s2): void
{
    if(!isset($match[$index])) return;

    $match[$index]['score1']=$s1;
    $match[$index]['score2']=$s2;

    if($s1>$s2){
        $match[$index]['winner']=$match[$index]['team1'];
    }elseif($s2>$s1){
        $match[$index]['winner']=$match[$index]['team2'];
    }
}

function getStandings(array $matches): array
{
    $table=[];

    foreach($matches as $m){

        foreach(['team1','team2'] as $side){

            if(empty($m[$side])) continue;

            $id=$m[$side]['id'];
            $nama=$m[$side]['nama_peserta'];

            if(!isset($table[$id])){
                $table[$id]=[
                    'nama'=>$nama,
                    'main'=>0,
                    'menang'=>0,
                    'kalah'=>0,
                    'seri'=>0,
                    'poin'=>0
                ];
            }
        }

        if(!$m['winner']) continue;

        $t1=$m['team1']['id'];
        $t2=$m['team2']['id'];

        $table[$t1]['main']++;
        $table[$t2]['main']++;

        if($m['winner']['id']==$t1){
            $table[$t1]['menang']++;
            $table[$t2]['kalah']++;
            $table[$t1]['poin']+=3;
        }else{
            $table[$t2]['menang']++;
            $table[$t1]['kalah']++;
            $table[$t2]['poin']+=3;
        }
    }

    usort($table,function($a,$b){
        return $b['poin'] <=> $a['poin'];
    });

    return $table;
}

function getJuaraGroup(array $standing,int $ambil=2): array
{
    return array_slice($standing,0,$ambil);
}
?>
