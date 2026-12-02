<?php
namespace App\Services;

use DOMDocument;
use DOMElement;
use DOMNode;

class CustomDietHtml {
    private const TAGS=['p','div','span','br','h1','h2','h3','h4','h5','h6','strong','b','em','i','u','s','ul','ol','li','table','thead','tbody','tfoot','tr','th','td','blockquote','hr','sub','sup','pre','code','caption','colgroup','col'];
    private const DROP=['script','style','iframe','object','embed','svg','math','template','form','input','button','textarea','select','link','meta','base','img','video','audio','noscript','head'];
    public static function clean(string $html): string {
        $doc=new DOMDocument('1.0','UTF-8');
        $doc->loadHTML('<?xml encoding="UTF-8"><html><body>'.$html.'</body></html>',LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
        $body=$doc->getElementsByTagName('body')->item(0);
        if(!$body)return '';
        $out=new DOMDocument('1.0','UTF-8');
        $root=$out->appendChild($out->createElement('div'));
        foreach($body->childNodes as $node) self::copy($node,$root,$out,0);
        $result='';
        foreach($root->childNodes as $node)$result.=$out->saveHTML($node);
        return $result;
    }
    private static function safeStyle(string $key,string $value):bool {
        if(in_array($key,['color','background-color'],true)) return (bool)preg_match('/^(#[0-9a-f]{3}(?:[0-9a-f]{3})?|rgb\\(\\s*\\d{1,3}\\s*,\\s*\\d{1,3}\\s*,\\s*\\d{1,3}\\s*\\)|black|white|red|green|blue|gray|grey|transparent)$/D',$value);
        if(in_array($key,['width','max-width','font-size','padding','padding-left','padding-right','padding-top','padding-bottom','margin-top','margin-bottom','text-indent'],true)) {
            if($value==='0')return true;
            if(!preg_match('/^(\\d{1,4}(?:\\.\\d{1,3})?)(px|pt|%|em|rem|cm|mm|in)$/D',$value,$m))return false;
            $n=(float)$m[1];$unit=$m[2];
            if($key==='font-size')return in_array($unit,['pt','px'],true)&&$n>=6&&$n<=48;
            if($unit==='%')return $n<=100;
            if($unit==='cm')return $n<=19;
            if($unit==='mm')return $n<=190;
            if($unit==='in')return $n<=7.5;
            if(in_array($unit,['em','rem'],true))return $n<=20;
            return $n<=760;
        }
        if($key==='vertical-align')return in_array($value,['top','middle','bottom','baseline'],true);
        if($key==='border-collapse')return in_array($value,['collapse','separate'],true);
        if($key==='line-height')return (bool)preg_match('/^[1-2](?:\\.\\d{1,2})?$/D',$value);
        return false;
    }
    private static function copy(DOMNode $node,DOMNode $parent,DOMDocument $out,int $depth):void {
        if($depth>80)return;
        if($node->nodeType===XML_TEXT_NODE){$parent->appendChild($out->createTextNode($node->nodeValue));return;}
        if(!$node instanceof DOMElement)return;
        $tag=strtolower($node->tagName);
        if(in_array($tag,self::DROP,true))return;
        $target=$parent;
        if(in_array($tag,self::TAGS,true)){
            $target=$parent->appendChild($out->createElement($tag));
            if(in_array($tag,['td','th'],true))foreach(['colspan','rowspan'] as $attr){
                $value=$node->getAttribute($attr);
                if(ctype_digit($value)&&(int)$value>=1&&(int)$value<=20)$target->setAttribute($attr,$value);
            }
            $style=$node->getAttribute('style');
            $safe=[];
            foreach(explode(';',$style) as $rule){
                $parts=explode(':',$rule,2);if(count($parts)!==2)continue;
                [$key,$value]=array_map(fn($v)=>strtolower(trim($v)),$parts);
                if(($key==='text-align'&&in_array($value,['left','center','right','justify'],true))||($key==='font-weight'&&in_array($value,['bold','normal','400','500','600','700'],true))||($key==='font-style'&&in_array($value,['italic','normal'],true))||($key==='text-decoration'&&in_array($value,['underline','line-through'],true)))$safe[]=$key.':'.$value;
            }
            foreach (explode(';',$style) as $rule) {
                $parts=explode(':',$rule,2); if(count($parts)!==2)continue;
                [$key,$value]=array_map(fn($v)=>strtolower(trim($v)),$parts);
                if (self::safeStyle($key,$value)) $safe[]=$key.':'.$value;
            }
            if (in_array($tag,['td','th','col','table'],true) && !$target->hasAttribute('style') && preg_match('/^\\d{1,3}%$/D',$node->getAttribute('width'))) $safe[]='width:'.$node->getAttribute('width');
            if($safe)$target->setAttribute('style',implode(';',array_unique($safe)));
        }
        foreach($node->childNodes as $child)self::copy($child,$target,$out,$depth+1);
    }
}