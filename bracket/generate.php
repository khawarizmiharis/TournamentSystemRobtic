<?php
require "../includes/auth.php";require "../config/database.php";
$count=(int)$conn->query("SELECT COUNT(*) n FROM teams")->fetch_assoc()["n"];
if($count<2){header("Location:index.php?msg=Minimal+2+tim");exit;}
$size=1;while($size<$count)$size*=2;if($size>64){header("Location:index.php?msg=Maksimal+64+tim");exit;}
$conn->query("DELETE FROM matches");
$teams=[];$q=$conn->query("SELECT id FROM teams ORDER BY seed IS NULL,seed,RAND()");while($r=$q->fetch_assoc())$teams[]=(int)$r["id"];
while(count($teams)<$size)$teams[]=null;
$rounds=(int)log($size,2);$matchNo=1;$roundMatchIds=[];
for($round=1;$round<=$rounds;$round++){
 $num=$size/(2**$round);$roundMatchIds[$round]=[];
 for($i=0;$i<$num;$i++){
   $t1=$round===1?$teams[$i*2]:null;$t2=$round===1?$teams[$i*2+1]:null;
   $st=$conn->prepare("INSERT INTO matches(round_no,match_no,team1_id,team2_id) VALUES(?,?,?,?)");
   $st->bind_param("iiii",$round,$matchNo,$t1,$t2);$st->execute();$roundMatchIds[$round][]=$conn->insert_id;$matchNo++;
 }
}
for($r=1;$r<$rounds;$r++){foreach($roundMatchIds[$r] as $i=>$mid){$next=$roundMatchIds[$r+1][intdiv($i,2)];$slot=($i%2)+1;$conn->query("UPDATE matches SET next_match_id=$next,next_slot=$slot WHERE id=$mid");}}
# Auto-advance BYE repeatedly
$changed=true;while($changed){$changed=false;$q=$conn->query("SELECT * FROM matches WHERE winner_id IS NULL ORDER BY round_no,id");
while($m=$q->fetch_assoc()){if(($m["team1_id"] && !$m["team2_id"])||(!$m["team1_id"]&&$m["team2_id"])){
 $w=$m["team1_id"]?:$m["team2_id"];$conn->query("UPDATE matches SET winner_id=$w WHERE id=".$m["id"]);
 if($m["next_match_id"]){$col=$m["next_slot"]==1?"team1_id":"team2_id";$conn->query("UPDATE matches SET $col=$w WHERE id=".$m["next_match_id"]);}
 $changed=true;
}}}
header("Location:index.php?msg=Bracket+berhasil+dibuat+$size+slot");exit;
?>