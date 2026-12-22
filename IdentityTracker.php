<?php 

/*

__PocketMine Plugin__
name=IdentityTracker
description=Whois/Alias with ClientID support and alt-detection.
version=1.1.0
author=tema1d
class=IdentityTracker
apiversion=12.1,12.2

*/

class IdentityTracker implements Plugin {

    private $api, $server, $path;

    public function __construct(ServerAPI $api, $server = false){
        $this->api = $api;
        $this->server = ServerAPI::request();
    }

    public function init(){
        $this->path = $this->api->plugin->configPath($this);
        if(!is_dir($this->path . 'players_ip/')) mkdir($this->path . 'players_ip/');
        if(!is_dir($this->path . 'players_cid/')) mkdir($this->path . 'players_cid/');
        $this->api->console->register("alias", "<username>", array($this, "cmdHandler"));
        $this->api->console->register("cid", "<username>", array($this, "cmdHandler"));
        $this->api->console->register("whois", "<username>", array($this, "cmdHandler"));
        $this->api->addHandler("player.join", array($this, "join"));
    }

    public function join($data) {
        $name = strtolower($data->iusername);
        $ip = $data->ip;
        $cid = $data->clientID;

        $firstLetter = $name[0];
        $ipFolder = $this->path . "players_ip/$firstLetter/";
        $cidFolder = $this->path . "players_cid/$firstLetter/";
        if (!is_dir($ipFolder)) @mkdir($ipFolder, 0777, true);
        if (!is_dir($cidFolder)) @mkdir($cidFolder, 0777, true);

        $ipFile = new Config($ipFolder . $name . '.txt', CONFIG_LIST);
        $ipFile->set($ip);
        $ipFile->save();

        $cidFile = new Config($cidFolder . $name . '.txt', CONFIG_LIST);
        $cidFile->set($cid);
        $cidFile->save();
    }

    public function cmdHandler($cmd, $params, $issuer, $alias){
        $target = strtolower(isset($params[0]) ? $params[0] : "");
        if ($target === "") return "Usage: /$cmd <nickname>";

        $player = $this->api->player->get($target);
        if(!$player instanceof Player){
            foreach($this->server->onlinePlayers as $p){
                if(stripos($p->username, $target) === 0){
                    $player = $p;
                    $target = strtolower($p->username);
                    break;
                }
            }
        }

        switch($cmd){
            case "whois":
                if(!$player instanceof Player) return "Player not found.";
                $ip = $player->ip;
                $cid = $player->clientID;

                $geoData = $this->asyncOperation("http://ip-api.com/json/" . $ip);
                $json = json_decode($geoData, true);
                if (!is_array($json)) return "Geo data error.";

                return "Nickname: " . $player->username . "\nIP: $ip\nCID: $cid\nLocation: " .
                    ucwords(strtolower($json['country'] ?? "Unknown")) . ", " .
                    ucwords(strtolower($json['regionName'] ?? "")) . ", " .
                    ucwords(strtolower($json['city'] ?? ""));
            case "alias":
                return $this->showAliases($target, $issuer, "players_ip", "IP");
            case "cid":
                return $this->showAliases($target, $issuer, "players_cid", "CID");
            default: return "";
        }
    }

    private function showAliases($name, $issuer, $folder, $label){
        $firstLetter = $name[0];
        $path = $this->path . "$folder/$firstLetter/" . $name . ".txt";
        if (!file_exists($path)) return "[Alias] No $label aliases found for $name.";
        $file = new Config($path, CONFIG_LIST);
        $data = $file->getAll(true);
        $aliases = implode(", ", $data);
        $twinks = [];
        foreach(glob($this->path . "$folder/*/*.txt") as $filePath){
            $cfg = new Config($filePath, CONFIG_LIST);
            $all = $cfg->getAll(true);
            foreach($data as $val){
                if(in_array($val, $all)){
                    $basename = basename($filePath, ".txt");
                    if($basename !== $name && !in_array($basename, $twinks)){
                        $twinks[] = $basename;
                    }
                }
            }
        }

        $msg = "[Alias] $label aliases of $name: $aliases";
        if(count($twinks) > 0){
            $msg .= "\n[Alias] Find twink's: ($label match): " . implode(", ", $twinks);
        }

        if ($issuer instanceof Player) {
            $issuer->sendChat($msg);
        } else {
            console($msg);
        }
        return "";
    }

    public function asyncOperation($url){
        $curl = curl_init();
        curl_setopt($curl, CURLOPT_URL, $url);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true); 
        $data = curl_exec($curl);
        curl_close($curl); 
        return $data;
    }

    public function __destruct(){}
}
